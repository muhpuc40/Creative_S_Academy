<?php

namespace Tests\Feature;

use App\Enums\AffiliateStatus;
use App\Http\Middleware\EnsureAdminIsActive;
use App\Models\Admin;
use App\Models\Affiliate;
use App\Models\AffiliateProfile;
use App\Models\Instructor;
use App\Models\InstructorProfile;
use App\Models\PayoutSetting;
use App\Models\Student;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Affiliate / instructor panel: Settings > Complete profile, and the admin's view of it. */
class ProfileDetailsTest extends TestCase
{
    use RefreshDatabase;

    private Affiliate $affiliate;
    private Instructor $instructor;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->affiliate = Affiliate::forceCreate(['name' => 'Karim', 'email' => 'karim@example.com', 'phone' => '01812345670', 'password' => 'secret123', 'verified_at' => now()]);
        AffiliateProfile::create(['affiliate_id' => $this->affiliate->id, 'ref_code' => 'KARIM1', 'status' => AffiliateStatus::Pending]);
        $this->instructor = Instructor::forceCreate(['name' => 'Nadia', 'email' => 'nadia@example.com', 'phone' => '01812345671', 'password' => 'secret123', 'status' => 'active', 'verified_at' => now()]);
    }

    private function api(Affiliate|Instructor|Student $user, string $method, string $path, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('t')->plainTextToken)
            ->json($method, '/api/v1/'.$user->userType().$path, $data);
    }

    private function shared(array $extra = []): array
    {
        return $extra + [
            'address' => 'House 12, Road 5, Dhanmondi',
            'district' => 'Dhaka',
            'id_type' => 'nid',
            'id_number' => '1990123456789',
            'id_document' => UploadedFile::fake()->image('nid.jpg', 800, 500),
            'payout_method' => 'mfs',
            'payout_provider' => 'bKash',
            'payout_account' => '01812345670',
            'payout_account_name' => 'Karim Uddin',
        ];
    }

    private function affiliateData(array $extra = []): array
    {
        return $this->shared($extra + [
            'work_plan' => 'I will share course reviews on my Facebook page.',
            'promo_links' => ['https://facebook.com/karim', 'https://youtube.com/@karim'],
        ]);
    }

    private function instructorData(array $extra = []): array
    {
        return $this->shared($extra + [
            'company' => 'Pixel Ltd.',
            'skills' => 'Illustrator, Figma',
            'experience_years' => 6,
            'social_url' => 'https://linkedin.com/in/nadia',
            'teach_subjects' => 'Graphic design',
        ]);
    }

    public function test_a_new_account_starts_incomplete_and_sign_up_fields_are_untouched(): void
    {
        $this->api($this->affiliate, 'GET', '/details')->assertOk()
            ->assertJsonPath('complete', false)
            ->assertJsonPath('details.has_id_document', false)
            ->assertJsonPath('options.payout_methods', ['mfs', 'bank'])
            ->assertJsonPath('options.mfs_providers', ['bKash', 'Nagad', 'Rocket']);

        $this->api($this->affiliate, 'GET', '/me')->assertOk()->assertJsonPath('profile_complete', false);
        $this->api($this->instructor, 'GET', '/me')->assertOk()->assertJsonPath('profile_complete', false);
    }

    public function test_an_affiliate_completes_their_profile(): void
    {
        $this->api($this->affiliate, 'POST', '/details', $this->affiliateData())
            ->assertOk()
            ->assertJsonPath('message', 'Your profile is complete.')
            ->assertJsonPath('complete', true)
            ->assertJsonPath('details.promo_links', ['https://facebook.com/karim', 'https://youtube.com/@karim'])
            ->assertJsonPath('details.has_id_document', true)
            ->assertJsonPath('details.payout_branch', null);

        $this->affiliate->refresh();
        $profile = $this->affiliate->profile;
        $this->assertSame('Dhaka', $profile->district);                // details go on affiliate_profiles
        $this->assertSame('KARIM1', $profile->ref_code);                // program data untouched
        $this->assertSame('Karim', $this->affiliate->name);           // sign-up data is not part of this form
        $this->assertSame('karim@example.com', $this->affiliate->email);
        Storage::disk('local')->assertExists($profile->id_documents);
        $this->assertStringStartsWith('id-documents/affiliate/', $profile->id_documents);

        $this->api($this->affiliate, 'GET', '/me')->assertJsonPath('profile_complete', true);
        $this->api($this->affiliate, 'GET', '/details/document')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_an_instructor_completes_their_profile_with_a_bank_account(): void
    {
        $this->api($this->instructor, 'POST', '/details', $this->instructorData([
            'payout_method' => 'bank', 'payout_provider' => 'Dutch-Bangla Bank', 'payout_branch' => 'Agrabad', 'payout_account' => '1234567890',
            'portfolio_url' => 'https://behance.net/nadia',
        ]))->assertOk()->assertJsonPath('complete', true)->assertJsonPath('details.payout_branch', 'Agrabad');

        $this->instructor->refresh();
        $profile = $this->instructor->profile;                         // made on the first save
        $this->assertSame(6, $profile->experience_years);
        $this->assertSame('Pixel Ltd.', $profile->company);
        $this->assertNull($profile->demo_url);                         // optional
        $this->assertNull($this->instructor->designation);             // the title is a Settings field: not needed here
        $this->assertSame(1, InstructorProfile::count());

        // saving again updates the same row
        $data = $this->instructorData(['company' => 'Studio 2']);
        unset($data['id_document']);
        $this->api($this->instructor, 'POST', '/details', $data)->assertOk()->assertJsonPath('complete', true);
        $this->assertSame(1, InstructorProfile::count());
        $this->assertSame('Studio 2', $this->instructor->profile()->value('company'));
    }

    public function test_the_profile_form_never_touches_the_instructors_title(): void
    {
        $this->instructor->update(['designation' => 'Senior Designer']);   // set in Settings > Profile

        $this->api($this->instructor, 'POST', '/details', $this->instructorData(['designation' => 'Hacked title']))
            ->assertOk()->assertJsonPath('complete', true)->assertJsonMissingPath('details.designation');

        $this->assertSame('Senior Designer', $this->instructor->fresh()->designation);
        $this->instructor->update(['designation' => null]);              // no title: the profile is still complete
        $this->api($this->instructor, 'GET', '/me')->assertJsonPath('profile_complete', true);
    }

    public function test_required_fields_and_rules(): void
    {
        $this->api($this->affiliate, 'POST', '/details', [])->assertUnprocessable()->assertJsonValidationErrors([
            'address', 'district', 'work_plan', 'promo_links', 'id_type', 'id_number', 'id_document',
            'payout_method', 'payout_provider', 'payout_account', 'payout_account_name',
        ]);

        $this->api($this->instructor, 'POST', '/details', [])->assertUnprocessable()->assertJsonValidationErrors([
            'company', 'skills', 'experience_years', 'social_url', 'teach_subjects',
        ])->assertJsonMissingValidationErrors(['designation', 'portfolio_url', 'demo_url', 'work_plan']);

        // bank needs a branch; mobile banking must be one of the three; cash can't be chosen here
        $this->api($this->affiliate, 'POST', '/details', $this->affiliateData(['payout_method' => 'bank', 'payout_provider' => 'City Bank']))
            ->assertJsonValidationErrors(['payout_branch' => 'Enter the branch name.']);
        $this->api($this->affiliate, 'POST', '/details', $this->affiliateData(['payout_provider' => 'Upay']))
            ->assertJsonValidationErrors(['payout_provider' => 'Choose bKash, Nagad or Rocket.']);
        $this->api($this->affiliate, 'POST', '/details', $this->affiliateData(['payout_method' => 'cash']))
            ->assertJsonValidationErrors('payout_method');

        // links: 1 to 5 full web addresses
        $this->api($this->affiliate, 'POST', '/details', $this->affiliateData(['promo_links' => ['facebook.com/karim']]))
            ->assertJsonValidationErrors('promo_links.0');
        $this->api($this->affiliate, 'POST', '/details', $this->affiliateData(['promo_links' => array_map(fn ($i) => "https://site{$i}.com", range(1, 6))]))
            ->assertJsonValidationErrors('promo_links');

        // the ID file: images or PDF, at most 5 MB
        $this->api($this->affiliate, 'POST', '/details', $this->affiliateData(['id_document' => UploadedFile::fake()->create('nid.docx', 10)]))
            ->assertJsonValidationErrors('id_document');
        $this->api($this->affiliate, 'POST', '/details', $this->affiliateData(['id_document' => UploadedFile::fake()->create('nid.pdf', 6000, 'application/pdf')]))
            ->assertJsonValidationErrors('id_document');
    }

    public function test_only_the_methods_turned_on_in_payout_settings_are_offered(): void
    {
        PayoutSetting::forAffiliates()->update(['payout_methods' => ['bank', 'cash']]);

        $this->api($this->affiliate, 'GET', '/details')->assertJsonPath('options.payout_methods', ['bank']);
        $this->api($this->affiliate, 'POST', '/details', $this->affiliateData())->assertJsonValidationErrors('payout_method');
    }

    public function test_saving_again_keeps_the_id_file_unless_a_new_one_is_sent(): void
    {
        $this->api($this->affiliate, 'POST', '/details', $this->affiliateData())->assertOk();
        $first = $this->affiliate->profile()->value('id_documents');

        // no file this time: allowed, the old one stays; switching to bank adds the branch
        $data = $this->affiliateData(['payout_method' => 'bank', 'payout_provider' => 'City Bank', 'payout_branch' => 'Gulshan', 'payout_account' => '998877']);
        unset($data['id_document']);
        $this->api($this->affiliate, 'POST', '/details', $data)->assertOk()->assertJsonPath('complete', true);
        $this->assertSame($first, $this->affiliate->profile()->value('id_documents'));

        // a new file replaces and deletes the old one; back to mobile banking clears the branch
        $this->api($this->affiliate, 'POST', '/details', $this->affiliateData(['id_document' => UploadedFile::fake()->create('passport.pdf', 100, 'application/pdf'), 'id_type' => 'passport']))->assertOk();
        $profile = $this->affiliate->profile()->first();
        $this->assertNotSame($first, $profile->id_documents);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($profile->id_documents);
        $this->assertNull($profile->payout_branch);
        $this->assertSame('passport', $profile->id_type);
    }

    public function test_students_cannot_use_it_and_users_only_see_their_own_file(): void
    {
        $student = Student::create(['name' => 'Rahim', 'email' => 'rahim@example.com', 'phone' => '01812345678', 'password' => 'secret123', 'status' => 'active', 'verified_at' => now(), 'verified_channel' => 'email']);
        $this->api($student, 'GET', '/details')->assertNotFound();

        $this->api($this->affiliate, 'POST', '/details', $this->affiliateData())->assertOk();
        $this->api($this->instructor, 'GET', '/details/document')->assertNotFound();   // has none of their own
    }

    public function test_the_admin_sees_the_details_and_the_id_file(): void
    {
        $this->api($this->affiliate, 'POST', '/details', $this->affiliateData())->assertOk();
        $admin = Admin::create(['name' => 'Minhaj', 'email' => 'admin@test.local', 'phone' => '01700000000', 'password' => 'secret123', 'status' => 'active']);
        $this->withoutMiddleware([ValidateCsrfToken::class, EnsureAdminIsActive::class]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'web');

        $this->get(route('admin.affiliates.index'))->assertOk()->assertSee(route('admin.affiliates.show', $this->affiliate));
        $this->get(route('admin.affiliates.show', $this->affiliate))->assertOk()
            ->assertSee('Profile complete')->assertSee('Dhanmondi')->assertSee('https://youtube.com/@karim')
            ->assertSee('1990123456789')->assertSee('bKash')->assertSee('View ID document')
            ->assertSee('Approve');                                   // still pending
        $file = $this->get(route('admin.affiliates.document', $this->affiliate))->assertOk();
        $this->assertStringContainsString('no-store', $file->headers->get('Cache-Control'));

        $this->get(route('admin.instructors.index'))->assertOk()->assertSee('Incomplete profile');
        $this->get(route('admin.instructors.show', $this->instructor))->assertOk()
            ->assertSee('Incomplete profile')->assertSee('No ID document uploaded yet.');
        $this->get(route('admin.instructors.document', $this->instructor))->assertNotFound();
    }

    public function test_the_admin_edits_each_profile_card(): void
    {
        $admin = Admin::create(['name' => 'Minhaj', 'email' => 'admin@test.local', 'phone' => '01700000000', 'password' => 'secret123', 'status' => 'active']);
        $this->withoutMiddleware([ValidateCsrfToken::class, EnsureAdminIsActive::class]);
        $this->actingAs($admin, 'web');
        $url = fn (string $section) => route('admin.affiliates.details', [$this->affiliate, $section]);
        $page = route('admin.affiliates.show', $this->affiliate);

        // every card has its pencil and dialog
        $this->get($page)->assertOk()->assertSee('Edit personal details')->assertSee('Edit payment receiving')
            ->assertSee('Edit identity')->assertSee('Edit work plan and links')->assertSee($url('work'));

        // personal: account fields + address/district
        $this->patch($url('personal'), ['_section' => 'personal', 'name' => 'Karim Uddin', 'email' => 'KARIM.U@example.com', 'phone' => '01812345679', 'address' => 'Agrabad', 'district' => 'Chattogram'])
            ->assertRedirect($page.'#profile')->assertSessionHas('success');
        $this->affiliate->refresh();
        $this->assertSame(['Karim Uddin', 'karim.u@example.com', '01812345679'], [$this->affiliate->name, $this->affiliate->email, $this->affiliate->phone]);
        $this->assertSame('Chattogram', $this->affiliate->profile->district);

        // the photo: upload, then replace (the old file is deleted), then remove
        Storage::fake('public');
        $personal = ['_section' => 'personal', 'name' => 'Karim Uddin', 'email' => 'karim.u@example.com', 'phone' => '01812345679'];
        $this->patch($url('personal'), $personal + ['avatar' => UploadedFile::fake()->image('me.jpg', 200, 200)])->assertSessionHasNoErrors();
        $first = $this->affiliate->fresh()->avatar;
        Storage::disk('public')->assertExists($first);
        $this->get($page)->assertSee($this->affiliate->fresh()->avatarUrl());
        $this->patch($url('personal'), $personal + ['avatar' => UploadedFile::fake()->image('new.png', 200, 200)])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($first);
        $this->patch($url('personal'), $personal + ['remove_avatar' => '1'])->assertSessionHasNoErrors();
        $this->assertNull($this->affiliate->fresh()->avatar);
        $this->patch($url('personal'), $personal + ['avatar' => UploadedFile::fake()->create('me.pdf', 10, 'application/pdf')])->assertSessionHasErrors('avatar');

        // a mistake sends them back with that dialog's section remembered
        Affiliate::forceCreate(['name' => 'Other', 'email' => 'other@example.com', 'phone' => '01812345600', 'password' => 'secret123']);
        $this->from($page)->patch($url('personal'), ['_section' => 'personal', 'name' => 'Karim', 'email' => 'other@example.com', 'phone' => '123'])
            ->assertRedirect($page)->assertSessionHasErrors(['email', 'phone'])->assertSessionHasInput('_section', 'personal');

        // payment: bank needs a branch; then mfs clears the branch; "Not set" clears everything
        $this->patch($url('payment'), ['_section' => 'payment', 'payout_method' => 'bank', 'payout_provider' => 'City Bank', 'payout_account' => '998877', 'payout_account_name' => 'Karim'])
            ->assertSessionHasErrors('payout_branch');
        $this->patch($url('payment'), ['_section' => 'payment', 'payout_method' => 'bank', 'payout_provider' => 'City Bank', 'payout_branch' => 'Gulshan', 'payout_account' => '998877', 'payout_account_name' => 'Karim'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Gulshan', $this->affiliate->profile()->value('payout_branch'));
        $this->patch($url('payment'), ['_section' => 'payment', 'payout_method' => 'mfs', 'payout_provider' => 'Nagad', 'payout_account' => '01812345679', 'payout_account_name' => 'Karim'])
            ->assertSessionHasNoErrors();
        $profile = $this->affiliate->profile()->first();
        $this->assertSame(['mfs', 'Nagad', null], [$profile->payout_method, $profile->payout_provider, $profile->payout_branch]);
        $this->patch($url('payment'), ['_section' => 'payment', 'payout_method' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->affiliate->profile()->value('payout_account'));

        // identity: a new file replaces the old one
        $this->patch($url('identity'), ['_section' => 'identity', 'id_type' => 'nid', 'id_number' => '1990123', 'id_document' => UploadedFile::fake()->image('a.jpg')])->assertSessionHasNoErrors();
        $first = $this->affiliate->profile()->value('id_documents');
        Storage::disk('local')->assertExists($first);
        $this->patch($url('identity'), ['_section' => 'identity', 'id_type' => 'passport', 'id_number' => 'A1234567', 'id_document' => UploadedFile::fake()->create('p.pdf', 50, 'application/pdf')])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($first);
        $this->assertSame('passport', $this->affiliate->profile()->value('id_type'));
        $this->patch($url('identity'), ['_section' => 'identity', 'id_type' => 'passport', 'id_number' => 'A1234567'])->assertSessionHasNoErrors();   // no file: keeps it
        $this->assertNotNull($this->affiliate->profile()->value('id_documents'));

        // work plan + links: empty rows are ignored, bad links and more than 5 are refused
        $this->patch($url('work'), ['_section' => 'work', 'work_plan' => 'YouTube reviews', 'promo_links' => ['https://youtube.com/@karim', '', ' https://fb.com/karim ']])->assertSessionHasNoErrors();
        $this->assertSame(['https://youtube.com/@karim', 'https://fb.com/karim'], $this->affiliate->profile()->first()->promo_links);
        $this->patch($url('work'), ['_section' => 'work', 'promo_links' => ['youtube.com/karim']])->assertSessionHasErrors('promo_links.0');
        $this->patch($url('work'), ['_section' => 'work', 'promo_links' => array_map(fn ($i) => "https://s{$i}.com", range(1, 6))])->assertSessionHasErrors('promo_links');

        $this->patch(route('admin.affiliates.show', $this->affiliate).'/details/other', [])->assertNotFound();
    }

    public function test_the_admin_edits_an_instructors_profile_cards_and_account(): void
    {
        $admin = Admin::create(['name' => 'Minhaj', 'email' => 'admin@test.local', 'phone' => '01700000000', 'password' => 'secret123', 'status' => 'active']);
        $this->withoutMiddleware([ValidateCsrfToken::class, EnsureAdminIsActive::class]);
        $this->actingAs($admin, 'web');
        $url = fn (string $section) => route('admin.instructors.details', [$this->instructor, $section]);
        $page = route('admin.instructors.show', $this->instructor);

        // the list has no eye icon (the name opens the page); the page has the Profile and Action tabs
        $this->get(route('admin.instructors.index'))->assertOk()->assertSee($page)->assertDontSee('View details');
        $this->get($page)->assertOk()->assertSee('Edit personal details')->assertSee('Edit payment receiving')
            ->assertSee('Edit identity')->assertSee('Edit professional details')->assertSee($url('professional'))
            ->assertSee('Instructor sign-up')->assertSee('Reset password')->assertSee(route('admin.instructors.account.force-logout', $this->instructor));

        // no profile row yet: the first edit creates it
        $this->assertSame(0, InstructorProfile::count());
        $this->patch($url('personal'), ['_section' => 'personal', 'name' => 'Nadia Islam', 'email' => 'NADIA.I@example.com', 'phone' => '01812345670', 'address' => ' Agrabad ', 'district' => 'Chattogram'])
            ->assertRedirect($page.'#profile')->assertSessionHas('success');
        $this->instructor->refresh();
        $this->assertSame(['Nadia Islam', 'nadia.i@example.com', 'Agrabad'], [$this->instructor->name, $this->instructor->email, $this->instructor->profile->address]);
        $this->assertSame(1, InstructorProfile::count());

        // professional: title and bio go on the instructor, the rest on the profile; empty clears; bad links are refused
        $this->patch($url('professional'), ['_section' => 'professional', 'designation' => 'Senior Designer', 'bio' => 'Ten years in design.',
            'company' => 'Pixel Ltd.', 'experience_years' => '6', 'skills' => 'Figma', 'teach_subjects' => 'UI design', 'social_url' => 'https://linkedin.com/in/nadia'])
            ->assertSessionHasNoErrors();
        $this->instructor->refresh();
        $this->assertSame(['Senior Designer', 'Ten years in design.', 'Pixel Ltd.', 6, null], [
            $this->instructor->designation, $this->instructor->bio, $this->instructor->profile->company, $this->instructor->profile->experience_years, $this->instructor->profile->portfolio_url,
        ]);
        $this->get($page)->assertSee('Senior Designer')->assertSee('linkedin.com/in/nadia')->assertSee('6 years');
        $this->patch($url('professional'), ['_section' => 'professional', 'social_url' => 'linkedin.com/nadia', 'experience_years' => '99'])
            ->assertSessionHasErrors(['social_url', 'experience_years']);
        $this->patch($url('professional'), ['_section' => 'professional', 'designation' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->instructor->fresh()->designation);

        // payment + identity use the same rules as an affiliate's
        $this->patch($url('payment'), ['_section' => 'payment', 'payout_method' => 'mfs', 'payout_provider' => 'Upay', 'payout_account' => '01812345670', 'payout_account_name' => 'Nadia'])
            ->assertSessionHasErrors('payout_provider');
        $this->patch($url('payment'), ['_section' => 'payment', 'payout_method' => 'mfs', 'payout_provider' => 'bKash', 'payout_account' => '01812345670', 'payout_account_name' => 'Nadia'])
            ->assertSessionHasNoErrors();
        $this->patch($url('identity'), ['_section' => 'identity', 'id_type' => 'nid', 'id_number' => '1990123', 'id_document' => UploadedFile::fake()->image('a.jpg')])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('id-documents/instructor/', $this->instructor->profile()->value('id_documents'));
        $this->get(route('admin.instructors.document', $this->instructor))->assertOk();
        $this->patch($page.'/details/work', [])->assertNotFound();

        // Action tab: the login account
        $this->instructor->createToken('panel');
        $this->post(route('admin.instructors.account.logout', $this->instructor))->assertSessionHas('success');
        $this->assertSame(0, $this->instructor->tokens()->count());
        $this->patch(route('admin.instructors.account.suspend', $this->instructor))->assertSessionHas('success');
        $this->get($page)->assertSee('This account is suspended');
        $this->patch(route('admin.instructors.account.reactivate', $this->instructor))->assertSessionHas('success');
        $this->assertTrue($this->instructor->fresh()->isActive());
        $this->put(route('admin.instructors.account.password', $this->instructor), ['password' => 'short'])->assertSessionHasErrors('password', null, 'password');
        $this->put(route('admin.instructors.account.password', $this->instructor), ['password' => 'NewPass123'])->assertSessionHas('success');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('NewPass123', $this->instructor->fresh()->password));
    }
}
