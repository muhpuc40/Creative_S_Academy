<?php

namespace Tests\Feature;

use App\Enums\AffiliateStatus;
use App\Enums\ApprovalStatus;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureAdminIsActive;
use App\Jobs\SendWelcomeEmail;
use App\Models\Admin;
use App\Models\Affiliate;
use App\Models\AffiliateProfile;
use App\Models\Instructor;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** People > Instructors and Affiliates: each admin decision reaches the user (bell), approval brings the welcome email. */
class ApprovalTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->withoutMiddleware([ValidateCsrfToken::class, EnsureAdminIsActive::class]);
        $this->admin = Admin::create(['name' => 'Admin', 'email' => 'admin@test.local', 'phone' => '01700000000', 'password' => 'secret123', 'status' => 'active']);
        $this->actingAs($this->admin, 'web');
    }

    private function instructor(string $email, ApprovalStatus $approval = ApprovalStatus::Pending): Instructor
    {
        return Instructor::forceCreate([
            'name' => 'Nadia '.$email, 'email' => $email, 'password' => 'secret123', 'status' => 'active', 'approval_status' => $approval,
        ]);
    }

    private function kinds(Instructor|Affiliate $user): array
    {
        return $user->notifications()->oldest()->pluck('type')->all();
    }

    public function test_instructors_list_puts_sign_ups_waiting_first_and_filters(): void
    {
        $this->instructor('old@example.com', ApprovalStatus::Approved);
        $this->instructor('new@example.com');
        $this->instructor('no@example.com', ApprovalStatus::Rejected);

        $this->get(route('admin.instructors.index'))->assertOk()
            ->assertSee('1 sign-up waiting for your decision.')
            ->assertSeeInOrder(['new@example.com', 'no@example.com', 'old@example.com']);
        $this->get(route('admin.instructors.index', ['status' => 'rejected']))->assertOk()
            ->assertSee('no@example.com')->assertDontSee('new@example.com');
    }

    public function test_approving_an_instructor_sends_the_bell_message_and_the_welcome_email(): void
    {
        $instructor = $this->instructor('nadia@example.com');
        $this->assertStringContainsString('/people/instructors/'.$instructor->public_id.'/', route('admin.instructors.approve', $instructor));
        $this->patch('/people/instructors/'.$instructor->id.'/approve')->assertNotFound();

        $this->patch(route('admin.instructors.approve', $instructor))->assertRedirect()->assertSessionHas('success');

        $instructor->refresh();
        $this->assertSame(ApprovalStatus::Approved, $instructor->approval_status);
        $this->assertSame($this->admin->id, $instructor->approved_by);
        $this->assertSame(['approved'], $this->kinds($instructor));
        Queue::assertPushed(SendWelcomeEmail::class, fn (SendWelcomeEmail $job) => $job->userType === 'instructor' && $job->userId === $instructor->id);

        // only once
        $this->patch(route('admin.instructors.approve', $instructor))->assertSessionHas('error');
        Queue::assertPushed(SendWelcomeEmail::class, 1);
    }

    public function test_rejecting_suspending_and_reactivating_an_instructor(): void
    {
        $rejected = $this->instructor('no@example.com');
        $this->patch(route('admin.instructors.reject', $rejected))->assertSessionHas('success');
        $this->assertSame(ApprovalStatus::Rejected, $rejected->refresh()->approval_status);
        $this->assertSame(['rejected'], $this->kinds($rejected));
        $this->patch(route('admin.instructors.suspend', $rejected))->assertSessionHas('error');

        $approved = $this->instructor('yes@example.com', ApprovalStatus::Approved);
        $approved->createToken('instructor', ['instructor']);
        $this->patch(route('admin.instructors.suspend', $approved))->assertSessionHas('success');
        $this->assertSame(UserStatus::Suspended, $approved->refresh()->status);
        $this->assertSame(0, $approved->tokens()->count(), 'signed out everywhere');

        $this->patch(route('admin.instructors.reactivate', $approved))->assertSessionHas('success');
        $this->assertSame(UserStatus::Active, $approved->refresh()->status);
        $this->assertSame(['reactivated'], $this->kinds($approved));
        Queue::assertNothingPushed();
    }

    public function test_only_approved_instructors_can_be_given_a_batch(): void
    {
        $pending = $this->instructor('wait@example.com');
        $approved = $this->instructor('yes@example.com', ApprovalStatus::Approved);

        $this->assertSame([$approved->id], Instructor::approved()->pluck('id')->all());
        $this->assertNotContains($pending->id, Instructor::approved()->pluck('id')->all());
    }

    public function test_each_affiliate_decision_reaches_the_affiliate(): void
    {
        $affiliate = Affiliate::forceCreate(['name' => 'Karim', 'email' => 'karim@example.com', 'phone' => '01812345671', 'password' => 'secret123', 'status' => 'active']);
        $profile = AffiliateProfile::create(['affiliate_id' => $affiliate->id, 'ref_code' => 'KARIM1', 'status' => AffiliateStatus::Pending]);

        $this->assertStringContainsString('/people/affiliates/'.$affiliate->public_id.'/', route('admin.affiliates.approve', $affiliate));
        $this->patch('/people/affiliates/'.$profile->id.'/approve')->assertNotFound();   // the profile id is not an address
        $this->patch(route('admin.affiliates.approve', $profile->affiliate))->assertSessionHas('success');
        Queue::assertPushed(SendWelcomeEmail::class, fn (SendWelcomeEmail $job) => $job->userType === 'affiliate' && $job->userId === $affiliate->id);
        $this->patch(route('admin.affiliates.suspend', $profile->affiliate))->assertSessionHas('success');
        $this->patch(route('admin.affiliates.reactivate', $profile->affiliate))->assertSessionHas('success');
        $this->assertSame(['approved', 'suspended', 'reactivated'], $this->kinds($affiliate));

        $other = Affiliate::forceCreate(['name' => 'Rafi', 'email' => 'rafi@example.com', 'phone' => '01812345672', 'password' => 'secret123', 'status' => 'active']);
        $otherProfile = AffiliateProfile::create(['affiliate_id' => $other->id, 'ref_code' => 'RAFI1', 'status' => AffiliateStatus::Pending]);
        $this->patch(route('admin.affiliates.reject', $otherProfile->affiliate))->assertSessionHas('success');
        $this->assertSame(['rejected'], $this->kinds($other));
        Queue::assertPushed(SendWelcomeEmail::class, 1); // no email for a rejection
    }

    public function test_an_admin_adds_an_approved_instructor(): void
    {
        $this->get(route('admin.instructors.create'))->assertOk()->assertSee('Add instructor');

        $this->post(route('admin.instructors.store'), [
            'name' => 'Farhana Kabir', 'email' => 'Farhana@Example.com', 'phone' => '01712 345678', 'designation' => 'Senior Laravel Developer',
            'bio' => 'Ten years of PHP.', 'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertRedirect(route('admin.instructors.index'))->assertSessionHas('success');

        $instructor = Instructor::where('email', 'farhana@example.com')->firstOrFail();
        $this->assertTrue($instructor->isApproved());
        $this->assertSame([$this->admin->id, '01712345678', 'Senior Laravel Developer', 'admin'], [$instructor->approved_by, $instructor->phone, $instructor->designation, $instructor->verified_channel]);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('secret123', $instructor->password));
        $this->assertSame(['approved'], $this->kinds($instructor));
        Queue::assertPushed(SendWelcomeEmail::class, fn (SendWelcomeEmail $job) => $job->userType === 'instructor' && $job->byAdmin);

        // the welcome email tells them how to set their own password
        app()->call([new SendWelcomeEmail('instructor', $instructor->id, true), 'handle']);
        $email = \Illuminate\Support\Facades\Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString('An instructor account has been created for you', $email);
        $this->assertStringContainsString('/forgot-password', $email);

        $this->post(route('admin.instructors.store'), ['name' => 'Again', 'email' => 'farhana@example.com', 'phone' => '0171', 'password' => 'short'])
            ->assertSessionHasErrors(['email', 'phone', 'password']);
    }

    public function test_an_admin_adds_an_approved_affiliate(): void
    {
        $this->get(route('admin.affiliates.create'))->assertOk()->assertSee('Ref code');
        $this->get(route('admin.affiliates.index'))->assertOk()->assertSee('Add affiliate');

        $this->post(route('admin.affiliates.store'), [
            'name' => 'Karim Ahmed', 'email' => 'karim@example.com', 'phone' => '01812345671', 'ref_code' => 'karim2026',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertRedirect(route('admin.affiliates.index'))->assertSessionHas('success');

        $affiliate = Affiliate::where('email', 'karim@example.com')->firstOrFail();
        $this->assertSame(['KARIM2026', AffiliateStatus::Approved, $this->admin->id], [$affiliate->profile->ref_code, $affiliate->profile->status, $affiliate->profile->approved_by]);
        $this->assertSame(['approved'], $this->kinds($affiliate));
        Queue::assertPushed(SendWelcomeEmail::class, fn (SendWelcomeEmail $job) => $job->userType === 'affiliate' && $job->byAdmin);

        // no ref code given: one is made from the name; a taken code is refused
        $this->post(route('admin.affiliates.store'), [
            'name' => 'Rafi Hasan', 'email' => 'rafi@example.com', 'phone' => '01812345672', 'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertSessionHas('success');
        $this->assertMatchesRegularExpression('/^RAFI\d{3}$/', Affiliate::where('email', 'rafi@example.com')->firstOrFail()->profile->ref_code);

        $this->post(route('admin.affiliates.store'), [
            'name' => 'Copy', 'email' => 'copy@example.com', 'phone' => '01812345673', 'ref_code' => 'KARIM2026', 'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertSessionHasErrors('ref_code');
    }
}
