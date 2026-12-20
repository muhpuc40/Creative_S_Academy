<?php

namespace Tests\Feature;

use App\Enums\AffiliateStatus;
use App\Enums\AttributionStatus;
use App\Enums\PayoutStatus;
use App\Jobs\SendPayoutUpdate;
use App\Models\Admin;
use App\Models\Affiliate;
use App\Models\AffiliateAttribution;
use App\Models\AffiliateClick;
use App\Models\AffiliateCommission;
use App\Models\AffiliatePayout;
use App\Models\AffiliateProfile;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Instructor;
use App\Models\InstructorEarning;
use App\Models\InstructorPayout;
use App\Models\InstructorProfile;
use App\Models\InstructorSettlement;
use App\Models\PaymentAccount;
use App\Models\PayoutSetting;
use App\Models\Student;
use App\Services\Checkout\CheckoutService;
use App\Services\Messaging\MessageService;
use App\Services\Payment\PaymentService;
use App\Services\Payout\PayoutService;
use Database\Seeders\BatchDemoSeeder;
use Database\Seeders\CourseDemoSeeder;
use Database\Seeders\DemoUsersSeeder;
use Database\Seeders\PaymentAccountDemoSeeder;
use Database\Seeders\UserTypeDeviceLimitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Payouts, the same for affiliates and instructors: a balance (available earnings - payouts asked/paid), a request
 * of a round amount (multiple of 100, at least the minimum), the admin pays or rejects, or they cancel.
 */
class PayoutTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;
    private Affiliate $affiliate;
    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([UserTypeDeviceLimitSeeder::class, DemoUsersSeeder::class, CourseDemoSeeder::class, BatchDemoSeeder::class, PaymentAccountDemoSeeder::class]);
        Queue::fake();
        PayoutSetting::forAffiliates()->update(['is_active' => true, 'commission_percent' => 10, 'hold_days' => 0, 'min_payout_amount' => 500, 'payout_day' => 10]);
        PayoutSetting::forInstructors()->update(['min_payout_amount' => 1000, 'payout_day' => 15]);
        $this->admin = Admin::firstOrFail();

        $this->affiliate = Affiliate::forceCreate(['name' => 'Rahim', 'email' => 'rahim.aff@example.com', 'phone' => '01812340001', 'password' => Hash::make('secret123'), 'verified_at' => now()]);
        AffiliateProfile::create(['affiliate_id' => $this->affiliate->id, 'ref_code' => 'RAHIMX1', 'status' => AffiliateStatus::Approved]);
        $this->student = Student::create(['name' => 'Nusrat Jahan', 'email' => 'nusrat@example.com', 'phone' => '01812345678', 'password' => 'secret123', 'status' => 'active', 'verified_at' => now(), 'verified_channel' => 'email']);
        $click = AffiliateClick::create(['affiliate_id' => $this->affiliate->id, 'visitor_token' => 'v1', 'landing_path' => '/']);
        AffiliateAttribution::create(['affiliate_id' => $this->affiliate->id, 'student_id' => $this->student->id, 'affiliate_click_id' => $click->id,
            'visitor_token' => 'v1', 'status' => AttributionStatus::Open, 'expires_at' => now()->addDays(30)]);
    }

    private function api(Affiliate|Instructor|Student $user, string $method, string $path = '/payouts', array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('t')->plainTextToken)->json($method, '/api/v1/'.$user->userType().$path, $data);
    }

    private function ask(Affiliate|Instructor $user, mixed $amount): TestResponse
    {
        return $this->api($user, 'POST', '/payouts', ['amount' => $amount]);
    }

    /** An available commission of exactly $amount (to test the rounding). */
    private function earn(float $amount, int $holdDays = 0, string $course = 'graphic-design'): void
    {
        $this->sell($course);
        AffiliateCommission::latest('id')->first()->update(['amount' => $amount, 'available_at' => now()->addDays($holdDays)]);
    }

    /** A referred student buys (and pays for) a course: the affiliate earns 10% of it. */
    private function sell(string $slug): void
    {
        $course = Course::where('slug', $slug)->firstOrFail();
        $order = app(CheckoutService::class)->checkout($this->student, null, [['course_id' => $course->id, 'batch_id' => Batch::where('course_list_id', $course->id)->value('id'), 'payment_plan' => 'full']], null);
        $due = $order->items->first()->installments->sole();
        $payment = app(PaymentService::class)->submit($this->student, $order->id, [$due->id], [
            'amount' => (float) $due->amount, 'method' => 'mfs', 'trx_id' => 'TRX'.$order->id, 'payment_account_id' => PaymentAccount::where('method', 'mfs')->value('id'), 'sender_account' => '01812345678',
        ]);
        app(PaymentService::class)->verify($this->admin, $payment);
    }

    private function addPaymentDetails(): void
    {
        $this->affiliate->profile->update(['payout_method' => 'mfs', 'payout_provider' => 'bKash', 'payout_account' => '01812340001', 'payout_account_name' => 'Rahim']);
    }

    public function test_an_affiliate_asks_for_a_round_amount_and_gets_paid(): void
    {
        $this->earn(600);

        // no payment details yet
        $this->api($this->affiliate, 'GET')->assertOk()
            ->assertJsonPath('summary.earned', 600)->assertJsonPath('summary.available', 600)->assertJsonPath('summary.max_request', 600)
            ->assertJsonPath('summary.minimum', 500)->assertJsonPath('summary.step', 100)->assertJsonPath('summary.payout_day', 10)
            ->assertJsonPath('summary.can_request', false)->assertJsonPath('summary.reason', PayoutService::NO_DETAILS)
            ->assertJsonPath('payment_details.complete', false)
            ->assertJsonPath('data', []);
        $this->ask($this->affiliate, 500)->assertUnprocessable()->assertJsonValidationErrors('amount');

        // they add where the money goes (Complete profile); the payouts page shows it
        $this->addPaymentDetails();
        $this->api($this->affiliate, 'GET')->assertJsonPath('payment_details.complete', true)->assertJsonPath('payment_details.payout_provider', 'bKash')
            ->assertJsonPath('summary.can_request', true);
        $this->api($this->affiliate, 'POST', '/payouts/details', ['payout_method' => 'mfs'])->assertNotFound();   // only on Complete profile

        // a round figure, at least the minimum, at most the balance
        foreach (['abc' => 'Enter an amount.', 550 => 'multiple of ৳100.00', 400 => 'The smallest payout is ৳500.00.', 700 => 'at most ৳600.00'] as $amount => $error) {
            $this->assertStringContainsString($error, $this->ask($this->affiliate, $amount)->assertUnprocessable()->json('errors.amount.0'));
        }

        $res = $this->ask($this->affiliate, 500)->assertCreated()->assertJsonPath('data.status', 'requested')->assertJsonPath('data.amount', 500);
        $this->assertStringContainsString('Payout requested', $res->json('message'));
        $res->assertJsonPath('summary.available', 100)->assertJsonPath('summary.requested', 500);
        $payout = AffiliatePayout::sole();

        // one request at a time
        $this->api($this->affiliate, 'GET')->assertJsonPath('summary.reason', PayoutService::OPEN_REQUEST)->assertJsonPath('data.0.status', 'requested');
        $this->ask($this->affiliate, 100)->assertUnprocessable();

        // the admin pays it
        app(PayoutService::class)->pay($this->admin, $payout, ' BK8X2K ', 'Sent by bKash');
        $payout->refresh();
        $this->assertSame(PayoutStatus::Paid, $payout->status);
        $this->assertSame('BK8X2K', $payout->trx_id);
        $this->assertSame($this->admin->id, $payout->paid_by);
        $this->assertSame(1, $this->affiliate->notifications()->where('type', 'payout_paid')->count());
        Queue::assertPushed(SendPayoutUpdate::class, fn ($job) => $job->type === 'affiliate' && $job->payoutId === $payout->id);
        $this->api($this->affiliate, 'GET')->assertJsonPath('data.0.status', 'paid')->assertJsonPath('data.0.trx_id', 'BK8X2K')
            ->assertJsonPath('summary.paid', 500)->assertJsonPath('summary.available', 100)->assertJsonPath('summary.requested', 0)
            ->assertJsonPath('summary.reason', PayoutService::BELOW_MINIMUM);

        // a decided payout can't be decided again
        $this->expectException(ValidationException::class);
        app(PayoutService::class)->reject($this->admin, $payout, 'Too late');
    }

    public function test_rejected_or_cancelled_money_is_back_in_the_balance(): void
    {
        $this->addPaymentDetails();
        $this->earn(1300);
        $this->ask($this->affiliate, 1000)->assertCreated();

        app(PayoutService::class)->reject($this->admin, AffiliatePayout::sole(), 'The bKash number is wrong.');
        $this->assertSame(1, $this->affiliate->notifications()->where('type', 'payout_rejected')->count());
        $this->api($this->affiliate, 'GET')->assertJsonPath('summary.available', 1300)->assertJsonPath('summary.can_request', true)
            ->assertJsonPath('data.0.status', 'rejected')->assertJsonPath('data.0.reject_reason', 'The bKash number is wrong.');

        // they take back a waiting request themselves
        $id = $this->ask($this->affiliate, 1300)->assertCreated()->json('data.id');
        $this->api($this->affiliate, 'POST', "/payouts/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('summary.available', 1300)->assertJsonPath('summary.can_request', true);
        $this->assertNotNull(AffiliatePayout::find($id)->cancelled_at);
        $this->api($this->affiliate, 'POST', "/payouts/{$id}/cancel")->assertUnprocessable();   // only a waiting one
        $this->assertSame(1, $this->affiliate->notifications()->where('type', 'payout_rejected')->count());   // no message for their own cancel

        // a paid one can't be taken back
        $paid = $this->ask($this->affiliate, 500)->json('data.id');
        app(PayoutService::class)->pay($this->admin, AffiliatePayout::find($paid), 'BK-2');
        $this->api($this->affiliate, 'POST', "/payouts/{$paid}/cancel")->assertUnprocessable();
        $this->api($this->affiliate, 'GET')->assertJsonPath('summary.available', 800);
    }

    public function test_an_open_request_of_a_deleted_account_can_still_be_paid_or_rejected(): void
    {
        $this->addPaymentDetails();
        $this->earn(1000);
        $this->ask($this->affiliate, 500)->assertCreated();
        $this->affiliate->delete();

        app(PayoutService::class)->reject($this->admin, AffiliatePayout::sole(), 'Account closed.');
        $this->assertSame(PayoutStatus::Rejected, AffiliatePayout::sole()->status);

        $payout = AffiliatePayout::create(['affiliate_id' => $this->affiliate->id, 'amount' => 500, 'status' => PayoutStatus::Requested, 'requested_at' => now()]);
        app(PayoutService::class)->pay($this->admin, $payout, 'BK-1');
        $this->assertSame(PayoutStatus::Paid, $payout->fresh()->status);

        // no email to a deleted account
        Mail::fake();
        (new SendPayoutUpdate('affiliate', $payout->id))->handle(app(MessageService::class));
        Mail::assertNothingOutgoing();
    }

    public function test_only_available_money_rounded_down_and_at_least_the_minimum(): void
    {
        $this->addPaymentDetails();
        PayoutSetting::forAffiliates()->update(['min_payout_amount' => 1000]);
        $this->earn(913.50);

        $this->api($this->affiliate, 'GET')->assertJsonPath('summary.available', 913.5)->assertJsonPath('summary.max_request', 900)
            ->assertJsonPath('summary.reason', PayoutService::BELOW_MINIMUM)
            ->assertJsonPath('summary.reason_text', 'You can ask for a payout once you have at least ৳1,000.00 available.');
        $this->ask($this->affiliate, 900)->assertUnprocessable();

        // money on hold isn't in the balance yet
        $this->earn(800, holdDays: 7, course: 'full-stack-web-development');
        $this->api($this->affiliate, 'GET')->assertJsonPath('summary.on_hold', 800)->assertJsonPath('summary.available', 913.5)
            ->assertJsonPath('summary.earned', 1713.5);

        $this->travel(8)->days();
        $this->api($this->affiliate, 'GET')->assertJsonPath('summary.on_hold', 0)->assertJsonPath('summary.max_request', 1700)->assertJsonPath('summary.can_request', true);
        $this->ask($this->affiliate, 1700)->assertCreated();
        $this->api($this->affiliate, 'GET')->assertJsonPath('summary.available', 13.5);
    }

    public function test_an_instructor_asks_for_part_of_their_settled_earnings(): void
    {
        $instructor = Instructor::where('email', 'instructor2@csa.com')->firstOrFail();   // no profile yet
        $batch = Batch::firstOrFail();
        $settlement = InstructorSettlement::create(['batch_list_id' => $batch->id, 'total_amount' => 1550, 'settled_by' => $this->admin->id, 'note' => 'Dec']);
        InstructorEarning::create(['instructor_settlement_id' => $settlement->id, 'instructor_id' => $instructor->id, 'batch_list_id' => $batch->id, 'amount' => 1550, 'recorded_count' => 3, 'live_count' => 2]);

        $this->api($instructor, 'GET')->assertOk()->assertJsonPath('summary.available', 1550)->assertJsonPath('summary.max_request', 1500)
            ->assertJsonPath('summary.on_hold', 0)->assertJsonPath('summary.minimum', 1000)->assertJsonPath('summary.payout_day', 15)
            ->assertJsonPath('summary.reason', PayoutService::NO_DETAILS);

        InstructorProfile::create(['instructor_id' => $instructor->id, 'payout_method' => 'bank', 'payout_provider' => 'City Bank', 'payout_account' => '998877', 'payout_account_name' => 'Tanvir']);
        $this->api($instructor, 'GET')->assertJsonPath('summary.reason', PayoutService::NO_DETAILS);   // a bank needs its branch
        $instructor->profile()->update(['payout_branch' => 'Agrabad']);
        $this->api($instructor, 'GET')->assertJsonPath('summary.can_request', true)->assertJsonPath('payment_details.payout_branch', 'Agrabad');

        $this->ask($instructor, 1000)->assertCreated()->assertJsonPath('data.amount', 1000);
        $payout = InstructorPayout::sole();
        app(PayoutService::class)->pay($this->admin, $payout, 'CITY-77');
        $this->assertSame(1, $instructor->notifications()->where('type', 'payout_paid')->count());
        $this->api($instructor, 'GET')->assertJsonPath('summary.paid', 1000)->assertJsonPath('summary.available', 550)->assertJsonPath('summary.reason', PayoutService::BELOW_MINIMUM);

        // the email renders
        (new SendPayoutUpdate('instructor', $payout->id))->handle(app(MessageService::class));
        $html = view('messages.payout-update.email', ['name' => 'Tanvir', 'paid' => true, 'amount' => '1,000.00', 'trxId' => 'CITY-77', 'sentTo' => 'City Bank 998877', 'note' => null, 'reason' => null, 'url' => 'https://x/payouts'])->render();
        $this->assertStringContainsString('CITY-77', $html);
    }

    public function test_people_only_see_their_own_and_students_cannot_use_it(): void
    {
        $this->addPaymentDetails();
        $this->earn(600);
        $id = $this->ask($this->affiliate, 500)->assertCreated()->json('data.id');

        $other = Affiliate::forceCreate(['name' => 'Karim', 'email' => 'karim.aff@example.com', 'phone' => '01812340002', 'password' => Hash::make('secret123'), 'verified_at' => now()]);
        AffiliateProfile::create(['affiliate_id' => $other->id, 'ref_code' => 'KARIMX1', 'status' => AffiliateStatus::Approved]);
        $this->api($other, 'GET')->assertOk()->assertJsonPath('data', [])->assertJsonPath('summary.requested', 0);
        $this->api($other, 'POST', "/payouts/{$id}/cancel")->assertNotFound();
        $this->assertSame(PayoutStatus::Requested, AffiliatePayout::find($id)->status);

        $this->api($this->student, 'GET')->assertNotFound();
    }
}
