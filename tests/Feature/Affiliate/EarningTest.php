<?php

namespace Tests\Feature\Affiliate;

use App\Enums\AffiliateStatus;
use App\Enums\AttributionStatus;
use App\Enums\UserStatus;
use App\Models\Admin;
use App\Models\Affiliate;
use App\Models\AffiliateAttribution;
use App\Models\AffiliateClick;
use App\Models\AffiliateCommission;
use App\Models\AffiliatePayout;
use App\Models\AffiliateProfile;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Order;
use App\Models\PaymentAccount;
use App\Models\PayoutSetting;
use App\Models\Student;
use App\Services\Checkout\CheckoutService;
use App\Services\Payment\PaymentService;
use Database\Seeders\BatchDemoSeeder;
use Database\Seeders\CourseDemoSeeder;
use Database\Seeders\DemoUsersSeeder;
use Database\Seeders\PaymentAccountDemoSeeder;
use Database\Seeders\UserTypeDeviceLimitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EarningTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;
    private Affiliate $affiliate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([UserTypeDeviceLimitSeeder::class, DemoUsersSeeder::class, CourseDemoSeeder::class, BatchDemoSeeder::class, PaymentAccountDemoSeeder::class]);
        PayoutSetting::forAffiliates()->update(['is_active' => true, 'commission_percent' => 10, 'hold_days' => 7]);

        $this->affiliate = $this->makeAffiliate('rahim.aff@example.com', '01812340001', 'RAHIMX1');
        $this->student = Student::create(['name' => 'Nusrat Jahan', 'email' => 'nusrat@example.com', 'phone' => '01812345678', 'password' => 'secret123', 'status' => 'active', 'verified_at' => now(), 'verified_channel' => 'email']);
        $click = AffiliateClick::create(['affiliate_id' => $this->affiliate->id, 'visitor_token' => 'v1', 'landing_path' => '/']);
        AffiliateAttribution::create(['affiliate_id' => $this->affiliate->id, 'student_id' => $this->student->id, 'affiliate_click_id' => $click->id,
            'visitor_token' => 'v1', 'status' => AttributionStatus::Open, 'expires_at' => now()->addDays(30)]);
    }

    private function makeAffiliate(string $email, string $phone, string $code): Affiliate
    {
        $affiliate = Affiliate::forceCreate(['name' => 'Aff', 'email' => $email, 'phone' => $phone, 'password' => Hash::make('secret123'), 'verified_at' => now()]);
        AffiliateProfile::create(['affiliate_id' => $affiliate->id, 'ref_code' => $code, 'status' => AffiliateStatus::Approved]);

        return $affiliate;
    }

    private function pay(Order $order, array $installmentIds, string $trx): void
    {
        $amount = (float) $order->items->flatMap->installments->whereIn('id', $installmentIds)->sum('amount');
        $payment = app(PaymentService::class)->submit($this->student, $order->id, $installmentIds, [
            'amount' => $amount, 'method' => 'mfs', 'trx_id' => $trx, 'payment_account_id' => PaymentAccount::where('method', 'mfs')->value('id'), 'sender_account' => '01812345678',
        ]);
        app(PaymentService::class)->verify(Admin::firstOrFail(), $payment);
    }

    public function test_each_verified_payment_earns_its_own_commission(): void
    {
        $course = Course::where('slug', 'full-stack-web-development')->firstOrFail();
        $order = app(CheckoutService::class)->checkout($this->student, null, [['course_id' => $course->id, 'batch_id' => Batch::where('course_list_id', $course->id)->value('id'), 'payment_plan' => 'installment']], null);
        $dues = $order->items->first()->installments->sortBy('sequence')->values();
        $net = (float) $order->items->first()->net_price;
        $token = $this->affiliate->createToken('t')->plainTextToken;
        $num = fn (float $n) => fmod($n, 1.0) == 0.0 ? (int) $n : $n; // JSON has no ".0"
        $first = round((float) $dues[0]->amount * 0.10, 2);

        $this->withToken($token)->getJson('/api/v1/affiliate/earnings')->assertOk()->assertJsonPath('summary.sales', 0)->assertJsonPath('data', []);

        // 1st installment verified: its own commission, on hold for hold_days (7)
        $this->pay($order, [$dues[0]->id], 'TRX1');
        $res = $this->getJson('/api/v1/affiliate/earnings')->assertOk()
            ->assertJsonPath('summary.sales', 1)
            ->assertJsonPath('summary.payments', 1)
            ->assertJsonPath('summary.total', $num($first))
            ->assertJsonPath('balance.on_hold', $num($first))
            ->assertJsonPath('balance.available', 0)
            ->assertJsonPath('data.0.status', 'on_hold')
            ->assertJsonPath('data.0.payment', $dues[0]->title)
            ->assertJsonPath('data.0.sale_amount', $num((float) $dues[0]->amount))
            ->assertJsonPath('data.0.course_price', $num($net))
            ->assertJsonPath('data.0.order_no', $order->order_no)
            ->assertJsonPath('data.0.student', 'Nusrat J.')
            ->assertJsonPath('data.0.email', 'nusrat@example.com')
            ->assertJsonPath('data.0.course', 'Full Stack Web Development')
            ->assertJsonMissingPath('data.0.installments_paid')
            ->assertJsonPath('data.0.rate_type', 'percent');
        $id = $res->json('data.0.id');

        $detail = $this->getJson("/api/v1/affiliate/earnings/{$id}")->assertOk()
            ->assertJsonPath('data.installments.0.status', 'paid')
            ->assertJsonPath('data.installments.0.is_this', true)
            ->assertJsonPath('data.installments.1.status', 'unpaid')
            ->assertJsonPath('data.installments.1.is_this', false)
            ->assertJsonPath('data.timeline.0.step', 'sold')
            ->assertJsonPath('data.timeline.1.step', 'available')
            ->assertJsonPath('data.timeline.1.done', false)
            ->assertJsonCount(2, 'data.timeline')
            ->assertJsonMissingPath('data.phone');
        $this->assertSame('10% of ৳'.number_format((float) $dues[0]->amount, 2).' = ৳'.number_format($first, 2), $detail->json('data.calculation'));

        // after the hold it is available (in the balance), even though the course is not fully paid
        $this->travel(8)->days();
        $this->getJson('/api/v1/affiliate/earnings')->assertJsonPath('data.0.status', 'available')->assertJsonPath('balance.available', $num($first))->assertJsonPath('balance.on_hold', 0);
        $this->getJson("/api/v1/affiliate/earnings/{$id}")->assertJsonPath('data.timeline.1.done', true);

        // the program rate changes before the 2nd installment: the 1st commission keeps its 10%, the 2nd gets 20%
        PayoutSetting::forAffiliates()->update(['commission_percent' => 20]);
        $second = round((float) $dues[1]->amount * 0.20, 2);
        $this->pay($order->fresh(['items.installments']), [$dues[1]->id], 'TRX2');
        $this->assertEquals([10.0, 20.0], AffiliateCommission::orderBy('id')->pluck('rate_value')->map(fn ($r) => (float) $r)->all());
        $this->assertEquals([$first, $second], AffiliateCommission::orderBy('id')->pluck('amount')->map(fn ($a) => (float) $a)->all());
        $this->getJson('/api/v1/affiliate/earnings?period=all')
            ->assertJsonPath('summary.sales', 1)          // still one course sold
            ->assertJsonPath('summary.payments', 2)
            ->assertJsonPath('summary.total', $num(round($first + $second, 2)))
            ->assertJsonPath('balance.available', $num($first))
            ->assertJsonPath('balance.on_hold', $num($second))
            ->assertJsonPath('data.0.status', 'on_hold')
            ->assertJsonPath('data.0.payment', $dues[1]->title)
            ->assertJsonPath('data.1.status', 'available');
        $this->getJson('/api/v1/affiliate/earnings?period=all&status=available')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/affiliate/earnings?period=all&status=on_hold')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/affiliate/earnings?period=all&status=ready')->assertUnprocessable();   // old filter names are gone

        // a payout is taken from the balance; the commission rows don't change
        AffiliatePayout::create(['affiliate_id' => $this->affiliate->id, 'amount' => 100, 'status' => 'paid', 'requested_at' => now()->subDay(), 'paid_at' => now(), 'trx_id' => 'PAYOUT77']);
        $this->getJson('/api/v1/affiliate/earnings?period=all')->assertJsonPath('balance.paid', 100)
            ->assertJsonPath('balance.available', $num(round($first - 100, 2)))->assertJsonPath('data.1.status', 'available');

        // someone else's commission is not visible
        $other = $this->makeAffiliate('karim.aff@example.com', '01812340002', 'KARIMX1');
        $this->app['auth']->forgetGuards();
        $this->withToken($other->createToken('t')->plainTextToken)->getJson("/api/v1/affiliate/earnings/{$id}")->assertNotFound();
        $this->getJson('/api/v1/affiliate/earnings?period=all')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/affiliate/earnings?status=nope')->assertUnprocessable();
    }

    public function test_the_admin_affiliate_page_shows_referrals_earnings_and_actions(): void
    {
        $course = Course::where('slug', 'full-stack-web-development')->firstOrFail();
        $order = app(CheckoutService::class)->checkout($this->student, null, [['course_id' => $course->id, 'batch_id' => Batch::where('course_list_id', $course->id)->value('id'), 'payment_plan' => 'installment']], null);
        $this->pay($order, [$order->items->first()->installments->sortBy('sequence')->first()->id], 'TRX1');
        AffiliateClick::create(['affiliate_id' => $this->affiliate->id, 'visitor_token' => 'v2', 'landing_path' => '/courses']);   // a visit, no sign-up
        $commission = AffiliateCommission::where('affiliate_id', $this->affiliate->id)->firstOrFail();

        $this->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, \App\Http\Middleware\EnsureAdminIsActive::class]);
        $this->actingAs(Admin::firstOrFail(), 'web');

        $page = $this->get(route('admin.affiliates.show', $this->affiliate))->assertOk();
        // tabs (with counts) and the shared header badges
        $page->assertSeeInOrder(['Profile', 'Referrals', '1', 'Earnings', '1', 'Action'])->assertDontSee('Ref code: RAHIMX1')->assertSeeInOrder(['Mobile', 'Ref code', 'RAHIMX1', 'Present address'])->assertSee('Incomplete profile');
        // Referrals: 2 clicks from 2 visitors, 1 sign-up who bought; the student links to their page
        $page->assertSeeInOrder(['Link clicks', '2', 'Visitors', '2', 'Sign-ups', '1', 'Bought', '1', 'Conversion', '50%'])
            ->assertSee('Nusrat Jahan')->assertSee(route('admin.students.show', $this->student));
        // every click is listed: the one that led to the sign-up, and the visit to /courses
        $page->assertSee('All link clicks')->assertSee('Visit only')->assertSee('/courses')->assertSee('Signed up');
        // Earnings: the first installment's commission, on hold (7 hold days), with that payment's amount
        $page->assertSee($order->order_no)->assertSee('Full Stack Web Development')->assertSee('On hold')
            ->assertSee('Tk '.number_format((float) $commission->base_amount, 2))->assertSee($commission->installment->title)
            ->assertSee('Tk '.number_format((float) $commission->amount, 2))->assertSee('10%');
        $page->assertDontSee('requested', false);
        $page->assertSeeInOrder(['Hold', 'Tk '.number_format((float) $commission->amount, 2), 'Balance', 'Tk 0.00', 'Requested', 'Tk 0.00', 'Paid out', 'Tk 0.00']);
        // money in an open payout request shows under "Requested"
        $commission->update(['available_at' => now()->subMinute()]);
        AffiliatePayout::create(['affiliate_id' => $this->affiliate->id, 'amount' => 100, 'status' => 'requested', 'requested_at' => now()]);
        $this->get(route('admin.affiliates.show', $this->affiliate))
            ->assertSeeInOrder(['Balance', 'Tk '.number_format((float) $commission->amount - 100, 2), 'Requested', 'Tk 100.00', 'Paid out', 'Tk 0.00'])->assertSee('Available');
        // amounts are shown as stored, never rounded: 369.60 stays 369.60 in the row and the totals
        $commission->update(['amount' => 369.60]);
        $this->get(route('admin.affiliates.show', $this->affiliate))
            ->assertSeeInOrder(['Balance', 'Tk 269.60'])->assertSee('Tk 369.60')->assertDontSee('Tk 370');
        // Action: program and account
        $page->assertSee('Suspend program')->assertSee('Reset password')->assertSee(route('admin.affiliates.account.suspend', $this->affiliate));

        // account suspend / reactivate is the LOGIN, separate from the program status
        $this->affiliate->createToken('t');
        $this->patch(route('admin.affiliates.account.suspend', $this->affiliate))->assertRedirect()->assertSessionHas('success');
        $this->assertSame(UserStatus::Suspended, $this->affiliate->fresh()->status);
        $this->assertSame(0, $this->affiliate->tokens()->count());
        $this->assertSame(AffiliateStatus::Approved, $this->affiliate->profile->fresh()->status);
        $this->patch(route('admin.affiliates.account.reactivate', $this->affiliate))->assertRedirect();
        $this->assertSame(UserStatus::Active, $this->affiliate->fresh()->status);

        $this->put(route('admin.affiliates.account.password', $this->affiliate), ['password' => 'NewPass123'])->assertSessionHas('success');
        $this->assertTrue(Hash::check('NewPass123', $this->affiliate->fresh()->password));
        $this->post(route('admin.affiliates.account.force-logout', $this->affiliate))->assertSessionHas('success');
    }
}
