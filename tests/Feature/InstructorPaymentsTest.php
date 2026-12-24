<?php

namespace Tests\Feature;

use App\Enums\PayoutStatus;
use App\Jobs\SendPayoutUpdate;
use App\Models\Admin;
use App\Models\Affiliate;
use App\Models\AffiliateProfile;
use App\Models\Batch;
use App\Models\Instructor;
use App\Models\InstructorEarning;
use App\Models\InstructorPayout;
use App\Models\InstructorProfile;
use App\Models\InstructorSettlement;
use App\Services\Payout\PayoutService;
use Database\Seeders\BatchDemoSeeder;
use Database\Seeders\CourseDemoSeeder;
use Database\Seeders\DemoUsersSeeder;
use Database\Seeders\UserTypeDeviceLimitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Sales > Payouts (every request: list, pay, reject) and the history on the person's own page. */
class InstructorPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;
    private Instructor $instructor;
    private Batch $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([UserTypeDeviceLimitSeeder::class, DemoUsersSeeder::class, CourseDemoSeeder::class, BatchDemoSeeder::class]);
        Queue::fake();
        $this->admin = Admin::firstOrFail();
        $this->instructor = Instructor::firstOrFail();
        $this->batch = Batch::firstOrFail();
        InstructorProfile::updateOrCreate(['instructor_id' => $this->instructor->id],
            ['payout_method' => 'mfs', 'payout_provider' => 'bKash', 'payout_account' => '01711111111', 'payout_account_name' => 'Karim']);
        $this->instructor->refresh();
    }

    private function signIn(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\EnsureAdminIsActive::class);
        $this->actingAs($this->admin, 'web');
    }

    private function earn(float $amount): void
    {
        $settlement = InstructorSettlement::create(['batch_list_id' => $this->batch->id, 'total_amount' => $amount, 'note' => 'December share', 'settled_by' => $this->admin->id]);
        InstructorEarning::create(['instructor_settlement_id' => $settlement->id, 'instructor_id' => $this->instructor->id, 'batch_list_id' => $this->batch->id, 'amount' => $amount, 'live_count' => 6]);
        $this->travel(1)->minutes();
    }

    private function ask(float $amount): InstructorPayout
    {
        $payout = app(PayoutService::class)->request($this->instructor, $amount);
        $this->travel(1)->minutes();

        return $payout;
    }

    private function decide(InstructorPayout $payout, string $action, array $data)
    {
        return $this->from($this->page())->patch(route('admin.payout-requests.'.$action, ['instructor', $payout->id]), $data);
    }

    private function page(): string
    {
        return route('admin.instructors.show', $this->instructor);
    }

    public function test_paying_keeps_the_account_and_the_history_shows_it(): void
    {
        $this->signIn();
        $this->earn(3500.50);
        $rejected = $this->ask(1000);
        $this->decide($rejected, 'reject', ['reason' => 'Wrong number'])->assertSessionHas('success');
        $payout = $this->ask(2000);

        $this->get($this->page())->assertOk()
            ->assertSee('December share')
            ->assertDontSee('Mark as paid')->assertDontSee(route('admin.payout-requests.pay', ['instructor', $payout->id]), false);   // history only
        $this->get(route('admin.payout-requests.show', ['instructor', $payout->id]))->assertOk()->assertSee('Mark as paid')->assertSee('01711111111');

        $this->decide($payout, 'pay', ['trx_id' => 'TRX777', 'note' => 'Thanks', 'account' => '01711111111'])->assertSessionHas('success');
        $payout->refresh();
        $this->assertSame(PayoutStatus::Paid, $payout->status);
        $this->assertSame($this->admin->id, $payout->paid_by);
        $this->assertSame(['mfs', 'bKash', '01711111111', 'Karim'], [$payout->payout_method, $payout->payout_provider, $payout->payout_account, $payout->payout_account_name]);
        Queue::assertPushed(SendPayoutUpdate::class, 2);
        $this->assertSame(2, $this->instructor->notifications()->whereIn('type', ['payout_paid', 'payout_rejected'])->count());

        // a new account later doesn't rewrite the old payout
        $this->instructor->profile->update(['payout_account' => '01999999999']);
        $this->assertSame('01711111111', $payout->fresh()->payout_account);

        // their panel's history shows that account, also after the change
        \Laravel\Sanctum\Sanctum::actingAs($this->instructor->fresh(), ['*']);
        $this->getJson('/api/v1/instructor/payouts')->assertOk()->assertJsonPath('data.0.sent_to', ['provider' => 'bKash', 'account' => '01711111111'])->assertJsonPath('data.1.sent_to', null);
        $this->actingAs($this->admin, 'web');

        $this->earn(100);
        $money = app(PayoutService::class)->summary($this->instructor);
        $this->assertSame(1600.5, $money['available']);
        $this->assertSame($money['earned'], $money['available'] + $money['requested'] + $money['paid']);

        // their page: Earnings and Payouts tabs, the same 4 cards on both
        $page = $this->get($this->page())->assertOk()->assertSeeInOrder(['Sent via', 'Sent to', 'Decided by', 'bKash', '01711111111'])->assertDontSee('TRX777')->assertDontSee('Wrong number')
            ->assertViewHas('earnings', fn ($rows) => $rows->total() === 2)->assertViewHas('payouts', fn ($rows) => $rows->total() === 2);
        $this->assertSame(2, substr_count($page->getContent(), 'title="Tk 1,600.50"'));
    }

    public function test_a_decided_request_cannot_be_decided_again(): void
    {
        $this->signIn();
        $this->earn(5000);
        $paid = $this->ask(1000);
        $this->decide($paid, 'pay', ['trx_id' => 'A1', 'account' => '01711111111'])->assertSessionHas('success');
        $this->decide($paid, 'pay', ['trx_id' => 'A2', 'account' => '01711111111'])->assertSessionHas('error');
        $this->decide($paid, 'reject', ['reason' => 'No'])->assertSessionHas('error');
        $this->assertSame('A1', $paid->fresh()->trx_id);

        $cancelled = $this->ask(1000);
        app(PayoutService::class)->cancel($this->instructor, $cancelled->id);
        $this->decide($cancelled, 'pay', ['trx_id' => 'A3', 'account' => '01711111111'])->assertSessionHas('error');
        $this->assertSame(PayoutStatus::Cancelled, $cancelled->fresh()->status);
    }

    public function test_bad_input_a_changed_account_and_guests_change_nothing(): void
    {
        $this->earn(5000);
        $payout = $this->ask(1000);
        $this->patch(route('admin.payout-requests.pay', ['instructor', $payout->id]), ['trx_id' => 'X'])->assertRedirect(route('admin.login'));
        $this->signIn();
        $this->decide($payout, 'pay', ['account' => '01711111111'])->assertSessionHasErrors('trx_id');
        $this->decide($payout, 'reject', [])->assertSessionHasErrors('reason');

        $this->instructor->profile->update(['payout_account' => '01999999999']);
        $this->decide($payout, 'pay', ['trx_id' => 'X', 'account' => '01711111111'])->assertSessionHasErrors('trx_id');
        $this->assertSame(PayoutStatus::Requested, $payout->fresh()->status);
    }

    public function test_the_payouts_page_lists_affiliates_and_instructors_together(): void
    {
        $this->signIn();
        $this->earn(5000);
        $payout = $this->ask(1000);
        $affiliate = Affiliate::forceCreate(['name' => 'Rahim Affiliate', 'email' => 'rahim.aff@example.com', 'phone' => '01812340001', 'password' => 'x', 'verified_at' => now()]);
        AffiliateProfile::create(['affiliate_id' => $affiliate->id, 'ref_code' => 'RAHIMX1', 'status' => 'approved', 'payout_method' => 'mfs', 'payout_provider' => 'Nagad', 'payout_account' => '01822222222', 'payout_account_name' => 'Rahim']);
        $other = $affiliate->payouts()->create(['amount' => 700, 'status' => PayoutStatus::Requested, 'requested_at' => now()]);
        $list = fn (array $query = []) => $this->get(route('admin.payout-requests.index', $query))->assertOk();

        $list()->assertSeeInOrder([$this->instructor->name, 'Rahim Affiliate'])->assertSee('01711111111')->assertSee('01822222222');   // the longest waiting first
        $list(['type' => 'affiliate', 'status' => 'requested'])->assertSee('Rahim Affiliate')->assertDontSee($this->instructor->name);
        $list(['q' => 'rahim', 'status' => ''])->assertSee('Rahim Affiliate')->assertDontSee($this->instructor->name);

        // an affiliate's request is paid the same way, and leaves the waiting list
        $this->patch(route('admin.payout-requests.pay', ['affiliate', $other->id]), ['trx_id' => 'NGD55', 'account' => '01822222222'])->assertSessionHas('success');
        $this->assertSame('01822222222', $other->fresh()->payout_account);
        $list()->assertDontSee('Rahim Affiliate');
        $list(['status' => 'paid'])->assertSee('NGD55');
        $this->get(route('admin.affiliates.show', $affiliate))->assertOk()->assertSee('Payout history')->assertSee('01822222222')->assertDontSee('Mark as paid');

        // decided ones have a page too; each side has its own numbers
        $this->get(route('admin.payout-requests.show', ['affiliate', $other->id]))->assertOk()->assertSee('NGD55')->assertDontSee('Mark as paid');
        $this->decide($payout, 'reject', ['reason' => 'Wrong number']);
        $this->get(route('admin.payout-requests.show', ['instructor', $payout->id]))->assertOk()->assertSee('Wrong number');
        $this->get(route('admin.payout-requests.show', ['affiliate', 9999]))->assertNotFound();
    }

    public function test_the_instructor_panel_lists_their_own_shares(): void
    {
        $this->earn(3500.50);
        $this->earn(100);
        $other = Instructor::whereKeyNot($this->instructor->id)->firstOrFail();
        $settlement = InstructorSettlement::create(['batch_list_id' => $this->batch->id, 'total_amount' => 900, 'note' => 'Secret note', 'settled_by' => $this->admin->id]);
        InstructorEarning::create(['instructor_settlement_id' => $settlement->id, 'instructor_id' => $other->id, 'batch_list_id' => $this->batch->id, 'amount' => 900]);

        $this->getJson('/api/v1/instructor/batch-earnings')->assertUnauthorized();
        \Laravel\Sanctum\Sanctum::actingAs($this->instructor, ['*']);
        $this->getJson('/api/v1/instructor/batch-earnings')->assertOk()
            ->assertJsonPath('summary', ['earned' => 3600.5, 'shares' => 2, 'batches' => 1])->assertJsonPath('balance.available', 3600.5)
            ->assertJsonCount(2, 'data')->assertJsonPath('data.1.amount', 3500.5)->assertJsonPath('data.1.live_count', 6)
            ->assertJsonPath('data.0.batch.code', $this->batch->code)->assertJsonPath('data.0.batch.course', $this->batch->course->title)
            ->assertJsonPath('data.0.note', 'December share')->assertJsonPath('data.0.status', 'available')->assertJsonPath('balance.on_hold', 0)->assertDontSee('Secret note')->assertDontSee($this->admin->name);   // the note of their own shares only

        \Laravel\Sanctum\Sanctum::actingAs(Affiliate::firstOrFail(), ['*']);
        $this->getJson('/api/v1/affiliate/batch-earnings')->assertNotFound();
        $this->getJson('/api/v1/instructor/batch-earnings')->assertForbidden();
        $this->getJson('/api/v1/affiliate/earnings')->assertOk();   // still the affiliate's own route
    }
}
