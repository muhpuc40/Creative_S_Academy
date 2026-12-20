<?php

namespace Tests\Feature;

use App\Enums\AffiliateStatus;
use App\Enums\AttributionStatus;
use App\Models\Admin;
use App\Models\Affiliate;
use App\Models\AffiliateAttribution;
use App\Models\AffiliateClick;
use App\Models\AffiliateCommission;
use App\Models\AffiliateProfile;
use App\Models\Batch;
use App\Models\Course;
use App\Models\CoursePrice;
use App\Models\Enrollment;
use App\Models\InstructorFundEntry;
use App\Models\Order;
use App\Models\PaymentAccount;
use App\Models\PayoutSetting;
use App\Models\Student;
use App\Services\Checkout\CheckoutService;
use App\Services\Enrollment\EnrollmentService;
use App\Services\Enrollment\RenewalService;
use App\Services\Payment\PaymentService;
use App\Services\Payout\PaymentShareService;
use Database\Seeders\BatchDemoSeeder;
use Database\Seeders\CourseDemoSeeder;
use Database\Seeders\DemoUsersSeeder;
use Database\Seeders\PaymentAccountDemoSeeder;
use Database\Seeders\UserTypeDeviceLimitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Every verified payment (full or one installment) is shared: the affiliate's commission (not on renewals)
 * and the batch's Instructor fund (renewals too). Rates are copied at that moment.
 */
class PaymentShareTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;
    private Affiliate $affiliate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([UserTypeDeviceLimitSeeder::class, DemoUsersSeeder::class, CourseDemoSeeder::class, BatchDemoSeeder::class, PaymentAccountDemoSeeder::class]);
        PayoutSetting::forAffiliates()->update(['is_active' => true, 'commission_percent' => 10, 'hold_days' => 7]);
        PayoutSetting::forInstructors()->update(['is_active' => true, 'commission_percent' => 40, 'hold_days' => 0]);

        $this->affiliate = Affiliate::forceCreate(['name' => 'Aff', 'email' => 'aff@example.com', 'phone' => '01812340001', 'password' => Hash::make('secret123'), 'verified_at' => now()]);
        AffiliateProfile::create(['affiliate_id' => $this->affiliate->id, 'ref_code' => 'AFFX1', 'status' => AffiliateStatus::Approved]);
        $this->student = Student::create(['name' => 'Nusrat Jahan', 'email' => 'nusrat@example.com', 'phone' => '01812345678', 'password' => 'secret123', 'status' => 'active', 'verified_at' => now(), 'verified_channel' => 'email']);
        $click = AffiliateClick::create(['affiliate_id' => $this->affiliate->id, 'visitor_token' => 'v1', 'landing_path' => '/']);
        AffiliateAttribution::create(['affiliate_id' => $this->affiliate->id, 'student_id' => $this->student->id, 'affiliate_click_id' => $click->id,
            'visitor_token' => 'v1', 'status' => AttributionStatus::Open, 'expires_at' => now()->addDays(30)]);
    }

    private function buy(string $slug, string $plan): Order
    {
        $course = Course::where('slug', $slug)->firstOrFail();

        return app(CheckoutService::class)->checkout($this->student, null, [['course_id' => $course->id, 'batch_id' => Batch::where('course_list_id', $course->id)->value('id'), 'payment_plan' => $plan]], null);
    }

    private function pay(Order $order, array $dueIds, string $trx): void
    {
        $amount = (float) $order->fresh('items.installments')->items->flatMap->installments->whereIn('id', $dueIds)->sum('amount');
        $payment = app(PaymentService::class)->submit($this->student, $order->id, $dueIds, [
            'amount' => $amount, 'method' => 'mfs', 'trx_id' => $trx, 'payment_account_id' => PaymentAccount::where('method', 'mfs')->value('id'), 'sender_account' => '01812345678',
        ]);
        app(PaymentService::class)->verify(Admin::firstOrFail(), $payment);
    }

    public function test_a_full_payment_shares_once(): void
    {
        $order = $this->buy('graphic-design', 'full');
        $item = $order->items->first();
        $due = $item->installments->sole();
        $this->pay($order, [$due->id], 'TRXF1');

        $entry = InstructorFundEntry::sole();
        $this->assertSame($item->batch_list_id, $entry->batch_list_id);
        $this->assertSame($due->id, $entry->order_item_installment_id);
        $this->assertNotNull($entry->payment_id);
        $this->assertEquals(40.0, (float) $entry->rate_percent);
        $this->assertEquals((float) $item->net_price, (float) $entry->base_amount);
        $this->assertEquals(round((float) $item->net_price * 0.4, 2), (float) $entry->amount);
        $this->assertFalse($entry->available_at->isFuture());                 // hold_days 0: can be settled now
        $this->assertSame(1, InstructorFundEntry::ready()->count());

        $commission = AffiliateCommission::sole();
        $this->assertEquals(round((float) $item->net_price * 0.1, 2), (float) $commission->amount);
        $this->assertSame('on_hold', $commission->displayStatus());          // affiliate hold_days 7
    }

    public function test_the_shares_never_add_up_to_more_than_the_payment(): void
    {
        // both shares at 50%: an odd paisa would round both halves up (500.01 + 500.01 > 1000.01)
        PayoutSetting::forAffiliates()->update(['commission_percent' => 50]);
        PayoutSetting::forInstructors()->update(['commission_percent' => 50]);
        CoursePrice::where('course_list_id', Course::where('slug', 'graphic-design')->value('id'))->update(['actual_price' => 1000.01]);
        $order = $this->buy('graphic-design', 'full');
        $due = $order->items->first()->installments->sole();
        $this->assertEquals(1000.01, (float) $due->amount);
        $this->pay($order, [$due->id], 'TRXHALF');

        $this->assertEquals(500.01, (float) AffiliateCommission::sole()->amount);
        $this->assertEquals(500.00, (float) InstructorFundEntry::sole()->amount);   // what was left
    }

    public function test_each_installment_shares_at_that_moments_rates(): void
    {
        $order = $this->buy('full-stack-web-development', 'installment');
        $dues = $order->items->first()->installments->sortBy('sequence')->values();

        $this->pay($order, [$dues[0]->id], 'TRXI1');
        $this->assertSame(1, InstructorFundEntry::count());
        $this->assertSame(1, AffiliateCommission::count());

        // settings change, then the 2nd installment: earned rows keep their rates
        PayoutSetting::forInstructors()->update(['commission_percent' => 30, 'hold_days' => 3]);
        PayoutSetting::forAffiliates()->update(['commission_percent' => 15]);
        $this->pay($order, [$dues[1]->id], 'TRXI2');

        $entries = InstructorFundEntry::orderBy('id')->get();
        $this->assertEquals([40.0, 30.0], $entries->map(fn ($e) => (float) $e->rate_percent)->all());
        $this->assertEquals([round((float) $dues[0]->amount * 0.4, 2), round((float) $dues[1]->amount * 0.3, 2)], $entries->map(fn ($e) => (float) $e->amount)->all());
        $this->assertTrue($entries[1]->available_at->isFuture());             // the new hold applies to the new row only
        $this->assertSame(1, InstructorFundEntry::onHold()->count());
        $this->assertEquals([10.0, 15.0], AffiliateCommission::orderBy('id')->pluck('rate_value')->map(fn ($r) => (float) $r)->all());
        $this->assertSame(1, AffiliateCommission::distinct()->count('affiliate_conversion_id'));   // one sale, two commissions
    }

    public function test_switched_off_programs_and_a_suspended_affiliate_earn_nothing_new(): void
    {
        $order = $this->buy('full-stack-web-development', 'installment');
        $dues = $order->items->first()->installments->sortBy('sequence')->values();

        PayoutSetting::forInstructors()->update(['is_active' => false]);
        $this->pay($order, [$dues[0]->id], 'TRXS1');
        $this->assertSame(0, InstructorFundEntry::count());
        $this->assertSame(1, AffiliateCommission::count());

        // the affiliate's program is suspended before the 2nd installment: no commission from it
        PayoutSetting::forInstructors()->update(['is_active' => true]);
        $this->affiliate->profile->update(['status' => AffiliateStatus::Suspended]);
        $this->pay($order, [$dues[1]->id], 'TRXS2');
        $this->assertSame(1, AffiliateCommission::count());
        $this->assertSame(1, InstructorFundEntry::count());
    }

    public function test_the_affiliate_program_switched_off(): void
    {
        PayoutSetting::forAffiliates()->update(['is_active' => false]);
        $order = $this->buy('graphic-design', 'full');
        $this->pay($order, [$order->items->first()->installments->sole()->id], 'TRXO1');

        $this->assertSame(0, AffiliateCommission::count());
        $this->assertSame(1, InstructorFundEntry::count());
    }

    public function test_a_renewal_fee_goes_to_the_instructor_fund_only(): void
    {
        $order = $this->buy('graphic-design', 'full');
        $this->pay($order, [$order->items->first()->installments->sole()->id], 'TRXR1');
        $enrollment = Enrollment::where('student_id', $this->student->id)->firstOrFail();
        CoursePrice::where('course_list_id', $enrollment->course_list_id)->update(['renewal_fee' => 1000, 'renewal_days' => 30]);
        $enrollment->update(['access_expires_at' => now()->addDay()]);

        $renewal = app(RenewalService::class)->create($enrollment, app(EnrollmentService::class));
        $this->assertInstanceOf(Order::class, $renewal, is_string($renewal) ? $renewal : '');
        $this->pay($renewal, [$renewal->items->first()->installments->sole()->id], 'TRXR2');

        $this->assertSame(2, InstructorFundEntry::count());
        $this->assertEquals(400.0, (float) InstructorFundEntry::latest('id')->first()->amount);   // 40% of the 1000 fee
        $this->assertSame(1, AffiliateCommission::count());                                       // only from the course itself
    }

    public function test_one_share_per_due_and_nothing_for_a_free_due(): void
    {
        $order = $this->buy('graphic-design', 'full');
        $due = $order->items->first()->installments->sole();
        $this->pay($order, [$due->id], 'TRXD1');

        // called again for the same due: nothing new
        app(PaymentShareService::class)->record($due->fresh('item'), null);
        $this->assertSame(1, InstructorFundEntry::count());
        $this->assertSame(1, AffiliateCommission::count());

        // a due of 0 (a free course in the cart) shares nothing
        $other = $this->buy('full-stack-web-development', 'full');
        $free = $other->items->first()->installments->sole();
        $free->update(['amount' => 0]);
        app(PaymentShareService::class)->record($free->fresh('item'), null);
        $this->assertSame(1, InstructorFundEntry::count());
    }
}
