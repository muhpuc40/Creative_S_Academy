<?php

namespace Tests\Feature;

use App\Enums\AffiliateStatus;
use App\Enums\AttributionStatus;
use App\Enums\CommissionStatus;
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
use App\Models\Order;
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

/** Payout requests, the same for affiliates and instructors: request all ready money, admin pays or rejects. */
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

    private function api(Affiliate|Instructor|Student $user, string $method, string $path = '/payouts'): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('t')->plainTextToken)->json($method, '/api/v1/'.$user->userType().$path);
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

    public function test_an_affiliate_requests_and_gets_paid(): void
    {
        $this->sell('graphic-design');
        $earned = (float) AffiliateCommission::sole()->amount;

        // no payment details yet
        $this->api($this->affiliate, 'GET')->assertOk()
            ->assertJsonPath('summary.ready', $earned == (int) $earned ? (int) $earned : $earned)
            ->assertJsonPath('summary.minimum', 500)
            ->assertJsonPath('summary.payout_day', 10)
            ->assertJsonPath('summary.can_request', false)
            ->assertJsonPath('summary.reason', PayoutService::NO_DETAILS)
            ->assertJsonPath('send_to', null)
            ->assertJsonPath('data', []);
        $this->api($this->affiliate, 'POST')->assertUnprocessable()->assertJsonValidationErrors('payout');

        $this->addPaymentDetails();
        $this->api($this->affiliate, 'GET')->assertJsonPath('summary.can_request', true)->assertJsonPath('send_to.provider', 'bKash');

        $res = $this->api($this->affiliate, 'POST')->assertCreated()->assertJsonPath('data.status', 'requested');
        $payout = AffiliatePayout::sole();
        $this->assertEquals($earned, (float) $payout->amount);
        $this->assertSame(CommissionStatus::Requested, AffiliateCommission::sole()->status);
        $this->assertSame($payout->id, AffiliateCommission::sole()->affiliate_payout_id);
        $this->assertStringContainsString('Payout requested', $res->json('message'));

        // one request at a time
        $this->api($this->affiliate, 'GET')->assertJsonPath('summary.can_request', false)->assertJsonPath('summary.reason', PayoutService::OPEN_REQUEST)
            ->assertJsonPath('summary.ready', 0)->assertJsonPath('data.0.status', 'requested');
        $this->api($this->affiliate, 'POST')->assertUnprocessable();

        // the admin pays it
        app(PayoutService::class)->pay($this->admin, $payout, ' BK8X2K ', 'Sent by bKash');
        $payout->refresh();
        $this->assertSame(PayoutStatus::Paid, $payout->status);
        $this->assertSame('BK8X2K', $payout->trx_id);
        $this->assertSame($this->admin->id, $payout->paid_by);
        $commission = AffiliateCommission::sole();
        $this->assertSame(CommissionStatus::Paid, $commission->status);
        $this->assertNotNull($commission->paid_at);
        $this->assertSame('paid', $commission->displayStatus());
        $this->assertSame(1, $this->affiliate->notifications()->where('type', 'payout_paid')->count());
        Queue::assertPushed(SendPayoutUpdate::class, fn ($job) => $job->type === 'affiliate' && $job->payoutId === $payout->id);
        $this->api($this->affiliate, 'GET')->assertJsonPath('data.0.status', 'paid')->assertJsonPath('data.0.trx_id', 'BK8X2K')
            ->assertJsonPath('summary.reason', PayoutService::BELOW_MINIMUM);

        // a decided payout can't be decided again
        $this->expectException(ValidationException::class);
        app(PayoutService::class)->reject($this->admin, $payout, 'Too late');
    }

    public function test_a_rejected_request_puts_the_money_back(): void
    {
        $this->sell('graphic-design');
        $this->addPaymentDetails();
        $this->api($this->affiliate, 'POST')->assertCreated();
        $payout = AffiliatePayout::sole();

        app(PayoutService::class)->reject($this->admin, $payout, 'The bKash number is wrong.');
        $this->assertSame(PayoutStatus::Rejected, $payout->fresh()->status);
        $commission = AffiliateCommission::sole();
        $this->assertSame(CommissionStatus::Available, $commission->status);
        $this->assertNull($commission->affiliate_payout_id);
        $this->assertSame(1, $this->affiliate->notifications()->where('type', 'payout_rejected')->count());

        // ready again: they can ask again
        $this->api($this->affiliate, 'GET')->assertJsonPath('summary.can_request', true)
            ->assertJsonPath('data.0.status', 'rejected')->assertJsonPath('data.0.reject_reason', 'The bKash number is wrong.');
        $this->api($this->affiliate, 'POST')->assertCreated();
        $this->assertSame(2, AffiliatePayout::count());
    }

    public function test_an_open_request_of_a_deleted_account_can_still_be_paid_or_rejected(): void
    {
        $this->sell('graphic-design');
        $this->sell('full-stack-web-development');
        $this->addPaymentDetails();
        $this->api($this->affiliate, 'POST')->assertCreated();
        $this->affiliate->delete();

        app(PayoutService::class)->reject($this->admin, AffiliatePayout::sole(), 'Account closed.');
        $this->assertSame(PayoutStatus::Rejected, AffiliatePayout::sole()->status);
        $this->assertSame(2, AffiliateCommission::where('status', CommissionStatus::Available)->count());

        AffiliateCommission::query()->update(['status' => CommissionStatus::Requested]);
        $payout = AffiliatePayout::create(['affiliate_id' => $this->affiliate->id, 'amount' => 10, 'status' => PayoutStatus::Requested, 'requested_at' => now()]);
        AffiliateCommission::query()->update(['affiliate_payout_id' => $payout->id]);
        app(PayoutService::class)->pay($this->admin, $payout, 'BK-1');
        $this->assertSame(PayoutStatus::Paid, $payout->fresh()->status);

        // no email to a deleted account
        Mail::fake();
        (new SendPayoutUpdate('affiliate', $payout->id))->handle(app(MessageService::class));
        Mail::assertNothingOutgoing();
    }

    public function test_only_ready_money_at_least_the_minimum(): void
    {
        $this->addPaymentDetails();
        PayoutSetting::forAffiliates()->update(['min_payout_amount' => 1000]);
        $this->sell('graphic-design');   // 10% of the course: below 1,000

        $this->api($this->affiliate, 'GET')->assertJsonPath('summary.reason', PayoutService::BELOW_MINIMUM)
            ->assertJsonPath('summary.reason_text', 'You can ask for a payout once you have at least ৳1,000 ready.');
        $this->api($this->affiliate, 'POST')->assertUnprocessable();

        // money still on hold is not part of a request
        PayoutSetting::forAffiliates()->update(['min_payout_amount' => 100, 'hold_days' => 7]);
        $this->sell('full-stack-web-development');
        $this->api($this->affiliate, 'POST')->assertCreated();
        $payout = AffiliatePayout::sole();
        $this->assertSame(1, $payout->commissions()->count());
        $this->assertSame('on_hold', AffiliateCommission::whereNull('affiliate_payout_id')->sole()->displayStatus());
        $this->assertEquals((float) AffiliateCommission::whereNull('affiliate_payout_id')->sole()->amount, $this->api($this->affiliate, 'GET')->json('summary.on_hold'));
    }

    public function test_an_instructor_requests_their_settled_earnings(): void
    {
        $instructor = Instructor::where('email', 'instructor2@csa.com')->firstOrFail();   // no Complete profile yet
        $batch = Batch::firstOrFail();
        $settlement = InstructorSettlement::create(['batch_list_id' => $batch->id, 'total_amount' => 1500, 'settled_by' => $this->admin->id]);
        InstructorEarning::create(['instructor_settlement_id' => $settlement->id, 'instructor_id' => $instructor->id, 'batch_list_id' => $batch->id, 'amount' => 1500, 'recorded_count' => 3, 'live_count' => 2]);

        $this->api($instructor, 'GET')->assertOk()->assertJsonPath('summary.ready', 1500)->assertJsonPath('summary.on_hold', 0)
            ->assertJsonPath('summary.minimum', 1000)->assertJsonPath('summary.payout_day', 15)
            ->assertJsonPath('summary.reason', PayoutService::NO_DETAILS);

        InstructorProfile::create(['instructor_id' => $instructor->id, 'payout_method' => 'bank', 'payout_provider' => 'City Bank', 'payout_account' => '998877', 'payout_account_name' => 'Tanvir']);
        $this->api($instructor, 'GET')->assertJsonPath('summary.reason', PayoutService::NO_DETAILS);   // a bank needs its branch
        $instructor->profile()->update(['payout_branch' => 'Agrabad']);

        $this->api($instructor, 'POST')->assertCreated()->assertJsonPath('data.amount', 1500);
        $payout = InstructorPayout::sole();
        $this->assertSame(CommissionStatus::Requested, InstructorEarning::sole()->status);

        app(PayoutService::class)->pay($this->admin, $payout, 'CITY-77');
        $this->assertSame(CommissionStatus::Paid, InstructorEarning::sole()->status);
        $this->assertSame(1, $instructor->notifications()->where('type', 'payout_paid')->count());
        $this->api($instructor, 'GET')->assertJsonPath('summary.paid', 1500)->assertJsonPath('summary.ready', 0);

        // the email renders
        (new SendPayoutUpdate('instructor', $payout->id))->handle(app(MessageService::class));
        $html = view('messages.payout-update.email', ['name' => 'Tanvir', 'paid' => true, 'amount' => '1,500.00', 'trxId' => 'CITY-77', 'sentTo' => 'City Bank 998877', 'note' => null, 'reason' => null, 'url' => 'https://x/payouts'])->render();
        $this->assertStringContainsString('CITY-77', $html);
    }

    public function test_people_only_see_their_own_and_students_cannot_use_it(): void
    {
        $this->sell('graphic-design');
        $this->addPaymentDetails();
        $this->api($this->affiliate, 'POST')->assertCreated();

        $other = Affiliate::forceCreate(['name' => 'Karim', 'email' => 'karim.aff@example.com', 'phone' => '01812340002', 'password' => Hash::make('secret123'), 'verified_at' => now()]);
        AffiliateProfile::create(['affiliate_id' => $other->id, 'ref_code' => 'KARIMX1', 'status' => AffiliateStatus::Approved]);
        $this->api($other, 'GET')->assertOk()->assertJsonPath('data', [])->assertJsonPath('summary.requested', 0);

        $this->api($this->student, 'GET')->assertNotFound();
    }
}
