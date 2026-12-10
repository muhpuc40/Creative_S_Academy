<?php

namespace Tests\Feature;

use App\Enums\AffiliateStatus;
use App\Enums\ApprovalStatus;
use App\Http\Middleware\EnsureAdminIsActive;
use App\Jobs\SendWelcomeEmail;
use App\Models\Admin;
use App\Models\Affiliate;
use App\Models\AffiliateProfile;
use App\Models\Instructor;
use App\Models\PayoutSetting;
use App\Models\Student;
use App\Services\Notification\StudentNotifier;
use App\Services\Notification\WelcomeService;
use Database\Seeders\UserTypeDeviceLimitSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class WelcomeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserTypeDeviceLimitSeeder::class);
        config([
            'messaging.show_login_code' => true,
            'sites.website' => 'https://site.test',
            'sites.affiliate' => 'https://affiliate.site.test',
            'sites.instructor' => 'https://instructor.site.test',
        ]);
        $this->app['env'] = 'local'; // the send-code answer includes the code (as on a dev machine)
    }

    /** register -> send-code -> verify; returns the sign-in token. */
    private function signUp(string $type, string $email, string $phone): string
    {
        $challenge = $this->postJson("/api/v1/{$type}/register", [
            'name' => 'Nadia Rahman', 'email' => $email, 'phone' => $phone, 'password' => 'secret123', 'device_id' => str_repeat('a', 64),
        ])->assertOk()->json('challenge_id');
        $code = $this->postJson("/api/v1/{$type}/login/send-code", ['challenge_id' => $challenge, 'channel' => 'email'])->assertOk()->json('debug_code');

        return $this->postJson("/api/v1/{$type}/login/verify", ['challenge_id' => $challenge, 'code' => $code])->assertOk()->json('token');
    }

    /** The emails the array mailer "sent" in this test (login codes included). @return list<Email> */
    private function sentEmails(): array
    {
        return Mail::mailer()->getSymfonyTransport()->messages()->map(fn ($sent) => $sent->getOriginalMessage())->values()->all();
    }

    /** Runs the job now (Queue::fake() would only record it) and returns the email it sent. */
    private function sendWelcome(string $type, int $id, bool $byAdmin = false): Email
    {
        app()->call([new SendWelcomeEmail($type, $id, $byAdmin), 'handle']);

        return collect($this->sentEmails())->last();
    }

    public function test_a_student_gets_the_email_at_once_affiliates_and_instructors_only_a_bell_message(): void
    {
        Queue::fake();

        $tokens = [
            'student' => $this->signUp('student', 'student@example.com', '01712345671'),
            'affiliate' => $this->signUp('affiliate', 'affiliate@example.com', '01712345672'),
            'instructor' => $this->signUp('instructor', 'instructor@example.com', '01712345673'),
        ];
        $users = ['student' => Student::firstOrFail(), 'affiliate' => Affiliate::firstOrFail(), 'instructor' => Instructor::firstOrFail()];

        foreach ($users as $type => $user) {
            $this->assertSame(['welcome'], $user->notifications()->pluck('type')->all(), "{$type}: one welcome message");
        }
        Queue::assertPushed(SendWelcomeEmail::class, 1);
        Queue::assertPushed(SendWelcomeEmail::class, fn (SendWelcomeEmail $job) => $job->userType === 'student' && !$job->byAdmin);

        // a new instructor waits for an admin; the panels see it in me
        $this->assertSame('pending', $users['instructor']->approval_status->value);
        $this->assertSame('/courses', $users['student']->notifications()->first()->data['url']);
        $this->assertStringContainsString("We're reviewing your account", $users['affiliate']->notifications()->first()->data['body']);
        $this->assertStringContainsString("We're reviewing your account", $users['instructor']->notifications()->first()->data['body']);

        // affiliates and instructors read their bell like students do; me carries the unread count
        foreach (['affiliate', 'instructor'] as $type) {
            $this->app['auth']->forgetGuards();
            $me = $this->withToken($tokens[$type])->getJson("/api/v1/{$type}/me")->assertOk()
                ->assertJsonPath('notifications.unread', 1)
                ->assertJsonMissingPath('notifications.push_available');
            if ($type === 'instructor') {
                $me->assertJsonPath('instructor.approval', 'pending');
            }
            $this->getJson("/api/v1/{$type}/notifications")->assertOk()
                ->assertJsonPath('data.0.kind', 'welcome')
                ->assertJsonPath('unread', 1);
            $this->postJson("/api/v1/{$type}/notifications/read-all")->assertOk()->assertJsonPath('unread', 0);
        }

        // students keep the browser-notification fields; a token of one kind can't read another's bell
        $this->app['auth']->forgetGuards();
        $this->withToken($tokens['student'])->getJson('/api/v1/student/me')->assertOk()
            ->assertJsonPath('notifications.unread', 1)
            ->assertJsonPath('notifications.push_available', false);
        $this->getJson('/api/v1/instructor/notifications')->assertForbidden();
    }

    public function test_the_email_uses_the_template_of_each_kind_of_user(): void
    {
        $student = Student::forceCreate(['name' => 'Rahim Uddin', 'email' => 'rahim@example.com', 'phone' => '01812345670', 'password' => 'secret123', 'status' => 'active']);
        $affiliate = Affiliate::forceCreate(['name' => 'Karim Ahmed', 'email' => 'karim@example.com', 'phone' => '01812345671', 'password' => 'secret123', 'status' => 'active']);
        AffiliateProfile::create(['affiliate_id' => $affiliate->id, 'ref_code' => 'KARIM1', 'status' => AffiliateStatus::Approved]);
        $instructor = Instructor::forceCreate(['name' => 'Nadia Islam', 'email' => 'nadia@example.com', 'phone' => '01812345672', 'password' => 'secret123', 'status' => 'active']);

        $toStudent = $this->sendWelcome('student', $student->id);
        $toAffiliate = $this->sendWelcome('affiliate', $affiliate->id);
        $toInstructor = $this->sendWelcome('instructor', $instructor->id);
        app()->call([new SendWelcomeEmail('student', 999), 'handle']); // deleted / unknown: nothing
        $this->assertCount(3, $this->sentEmails());

        $this->assertSame('rahim@example.com', $toStudent->getTo()[0]->getAddress());
        $this->assertSame('Welcome to '.config('app.name'), $toStudent->getSubject());
        $this->assertStringContainsString('Hello Rahim Uddin', $toStudent->getHtmlBody());
        $this->assertStringContainsString('href="https://site.test/courses"', $toStudent->getHtmlBody());
        $this->assertStringContainsString('01*******70', $toStudent->getHtmlBody());
        $this->assertStringNotContainsString('01812345670', $toStudent->getHtmlBody(), 'the phone number is masked');
        $this->assertStringNotContainsString('Forgot password', $toStudent->getHtmlBody());

        $this->assertSame('Welcome to the '.config('app.name').' affiliate program', $toAffiliate->getSubject());
        $this->assertStringContainsString('Your account is approved', $toAffiliate->getHtmlBody());
        $this->assertStringContainsString('href="https://affiliate.site.test"', $toAffiliate->getHtmlBody());

        $this->assertSame('Welcome to '.config('app.name').': your instructor account is approved', $toInstructor->getSubject());
        $this->assertStringContainsString('Complete your profile', $toInstructor->getHtmlBody());
        $this->assertStringContainsString('href="https://instructor.site.test/settings"', $toInstructor->getHtmlBody());
    }

    public function test_no_email_for_an_account_that_is_not_approved_when_the_job_runs(): void
    {
        $instructor = Instructor::forceCreate(['name' => 'Nadia Islam', 'email' => 'nadia@example.com', 'phone' => '01812345672', 'password' => 'secret123', 'status' => 'active', 'approval_status' => ApprovalStatus::Rejected]);
        $affiliate = Affiliate::forceCreate(['name' => 'Karim Ahmed', 'email' => 'karim@example.com', 'phone' => '01812345671', 'password' => 'secret123', 'status' => 'active']);
        AffiliateProfile::create(['affiliate_id' => $affiliate->id, 'ref_code' => 'KARIM1', 'status' => AffiliateStatus::Pending]);

        app()->call([new SendWelcomeEmail('instructor', $instructor->id), 'handle']);
        app()->call([new SendWelcomeEmail('affiliate', $affiliate->id), 'handle']);

        $this->assertCount(0, $this->sentEmails());
    }

    public function test_an_affiliate_approved_at_once_gets_the_email_at_sign_up(): void
    {
        Queue::fake();
        PayoutSetting::forAffiliates()->update(['is_active' => true, 'auto_approve' => true]);
        $this->signUp('affiliate', 'affiliate@example.com', '01712345672');
        $affiliate = Affiliate::firstOrFail();

        $this->assertSame(['approved'], $affiliate->notifications()->pluck('type')->all());
        Queue::assertPushed(SendWelcomeEmail::class, fn (SendWelcomeEmail $job) => $job->userType === 'affiliate' && $job->userId === $affiliate->id);
    }

    public function test_a_student_added_by_an_admin_is_welcomed_with_a_way_to_set_a_password(): void
    {
        Queue::fake();
        $this->withoutMiddleware([ValidateCsrfToken::class, EnsureAdminIsActive::class]);
        $admin = Admin::create(['name' => 'Admin', 'email' => 'admin@test.local', 'phone' => '01700000000', 'password' => 'secret123', 'status' => 'active']);

        $this->actingAs($admin, 'web')->post(route('admin.students.store'), [
            'name' => 'Sadia Akter', 'email' => 'sadia@example.com', 'phone' => '01912345678', 'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertRedirect();

        $student = Student::where('email', 'sadia@example.com')->firstOrFail();
        $this->assertSame(['welcome'], $student->notifications()->pluck('type')->all());
        Queue::assertPushed(SendWelcomeEmail::class, fn (SendWelcomeEmail $job) => $job->userType === 'student' && $job->byAdmin);

        $body = $this->sendWelcome('student', $student->id, true)->getHtmlBody();
        $this->assertStringContainsString('An account has been created for you', $body);
        $this->assertStringContainsString('href="https://site.test/forgot-password"', $body);
    }

    public function test_a_failing_welcome_never_stops_the_sign_up(): void
    {
        Queue::fake();
        $this->mock(StudentNotifier::class)->shouldReceive('welcome')->andThrow(new \RuntimeException('database hiccup'));

        $this->signUp('student', 'student@example.com', '01712345671');

        $this->assertSame(1, Student::count());
        Queue::assertPushed(SendWelcomeEmail::class, 1); // the email still goes
    }

    public function test_the_welcome_service_skips_the_email_when_there_is_no_address(): void
    {
        Queue::fake();
        $student = Student::forceCreate(['name' => 'No Email', 'email' => '', 'phone' => '01812345679', 'password' => 'secret123', 'status' => 'active']);

        app(WelcomeService::class)->welcome($student);

        $this->assertSame(1, $student->notifications()->count());
        Queue::assertNothingPushed();
    }
}
