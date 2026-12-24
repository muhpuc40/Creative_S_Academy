<?php

namespace Tests\Feature;

use App\Enums\ItemType;
use App\Http\Middleware\EnsureAdminIsActive;
use App\Models\Admin;
use App\Models\Batch;
use App\Models\BatchClassSchedule;
use App\Models\Course;
use App\Models\CourseModuleItem;
use App\Models\Instructor;
use App\Models\InstructorEarning;
use App\Models\InstructorSettlement;
use App\Models\PaymentAccount;
use App\Models\PayoutSetting;
use App\Models\Student;
use App\Services\Checkout\CheckoutService;
use App\Services\Payment\PaymentService;
use App\Services\Payout\PayoutService;
use App\Services\Payout\SettlementService;
use Database\Seeders\BatchDemoSeeder;
use Database\Seeders\CourseDemoSeeder;
use Database\Seeders\DemoUsersSeeder;
use Database\Seeders\PaymentAccountDemoSeeder;
use Database\Seeders\UserTypeDeviceLimitSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Batch > Instructor fund: the admin shares the ready money among the instructors any time, as often as they
 * like. The suggestion goes by classes taught (recorded already available + live held). Every class has an instructor.
 */
class SettlementTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;
    private Batch $batch;
    private Instructor $first;
    private Instructor $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([UserTypeDeviceLimitSeeder::class, DemoUsersSeeder::class, CourseDemoSeeder::class, BatchDemoSeeder::class, PaymentAccountDemoSeeder::class]);
        PayoutSetting::forInstructors()->update(['is_active' => true, 'commission_percent' => 40, 'hold_days' => 0]);
        $this->admin = Admin::firstOrFail();

        $course = Course::where('slug', 'graphic-design')->firstOrFail();
        $this->batch = Batch::where('course_list_id', $course->id)->orderBy('id')->firstOrFail();
        [$this->first, $this->second] = Instructor::orderBy('id')->take(2)->get()->all();

        // a known schedule: first taught 2 recorded + 1 live, second 1 live; the rest doesn't count
        $item = fn (ItemType $type) => CourseModuleItem::whereIn('course_modules_id', $course->modules()->pluck('course_modules.id'))->where('item_type', $type)->value('id');
        $this->batch->classes()->each(fn ($class) => $class->delete());
        $add = fn (Instructor $who, ItemType $type, string $status, $at) => $this->batch->classes()->create([
            'course_module_items_id' => $item($type), 'class_start_time' => $at, 'duration_minutes' => 60, 'instructor_id' => $who->id, 'status' => $status,
        ]);
        $add($this->first, ItemType::Recorded, 'scheduled', now()->subDays(3));     // available already
        $add($this->first, ItemType::Recorded, 'held', now()->subDay());
        $add($this->first, ItemType::Live, 'held', now()->subDays(2));
        $add($this->second, ItemType::Live, 'held', now()->subDay());
        $add($this->second, ItemType::Recorded, 'scheduled', now()->addDays(2));     // not available yet
        $add($this->second, ItemType::Recorded, 'cancelled', now()->subDays(4));
        $add($this->second, ItemType::Live, 'scheduled', now()->addDay());           // not held yet
        $add($this->second, ItemType::Live, 'cancelled', now()->subDays(5));
    }

    /** A student buys this batch in full and the admin verifies it: 40% goes to the fund. */
    private function sale(string $email): float
    {
        $student = Student::create(['name' => 'Student', 'email' => $email, 'phone' => '0181'.random_int(1000000, 9999999), 'password' => 'secret123', 'status' => 'active', 'verified_at' => now(), 'verified_channel' => 'email']);
        $order = app(CheckoutService::class)->checkout($student, null, [['course_id' => $this->batch->course_list_id, 'batch_id' => $this->batch->id, 'payment_plan' => 'full']], null);
        $due = $order->items->first()->installments->sole();
        $payment = app(PaymentService::class)->submit($student, $order->id, [$due->id], [
            'amount' => (float) $due->amount, 'method' => 'mfs', 'trx_id' => 'TRX'.random_int(10000, 99999), 'payment_account_id' => PaymentAccount::where('method', 'mfs')->value('id'), 'sender_account' => '01812345678',
        ]);
        app(PaymentService::class)->verify($this->admin, $payment);

        return round((float) $due->amount * 0.4, 2);
    }

    private function actingAsAdmin(): void
    {
        $this->withoutMiddleware([ValidateCsrfToken::class, EnsureAdminIsActive::class]);
        $this->actingAs($this->admin, 'web');
    }

    public function test_classes_count_and_the_suggestion_splits_the_ready_money(): void
    {
        $service = app(SettlementService::class);
        $counts = $service->classCounts($this->batch);

        $this->assertSame([$this->first->id, $this->second->id], $counts->keys()->all());
        $this->assertSame(['recorded' => 2, 'live' => 1, 'classes' => 3], array_diff_key($counts[$this->first->id], ['instructor' => 1]));
        $this->assertSame(['recorded' => 0, 'live' => 1, 'classes' => 1], array_diff_key($counts[$this->second->id], ['instructor' => 1]));

        // 3 : 1, in whole cents that add up exactly
        $this->assertSame([$this->first->id => 750.0, $this->second->id => 250.0], $service->suggest(1000, $counts));
        $split = $service->suggest(100.01, $counts);
        $this->assertEqualsWithDelta(100.01, array_sum($split), 0.001);
        $this->assertSame([$this->first->id => 75.01, $this->second->id => 25.0], $split);
        $this->assertSame([$this->first->id => 0.0, $this->second->id => 0.0], $service->suggest(0, $counts));
    }

    public function test_the_admin_settles_any_time_and_never_more_than_is_ready(): void
    {
        $service = app(SettlementService::class);
        $fund = $this->sale('one@example.com');
        $this->assertEquals(['received' => $fund, 'on_hold' => 0.0, 'settled' => 0.0, 'ready' => $fund, 'payments' => 1], $service->fund($this->batch));

        // too much, nothing, someone unknown, or an instructor who didn't teach here: refused
        $outsider = Instructor::whereNotIn('id', [$this->first->id, $this->second->id])->firstOrFail();
        foreach ([[$this->first->id => $fund + 1], [$this->first->id => 0], [999999 => 10], [$outsider->id => 10]] as $shares) {
            try {
                $service->settle($this->admin, $this->batch, $shares, 'Note');
                $this->fail('settled '.json_encode($shares));
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('shares', $e->errors());
            }
        }
        // a note is a must
        try {
            $service->settle($this->admin, $this->batch, [$this->first->id => 10], '  ');
            $this->fail('settled without a note');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('note', $e->errors());
        }
        $this->assertSame(0, InstructorSettlement::count());

        // part of it now (one instructor gets nothing this time)
        $settlement = $service->settle($this->admin, $this->batch, [$this->first->id => 100, $this->second->id => 0], 'First part');
        $this->assertEquals(100.0, (float) $settlement->total_amount);
        $earning = InstructorEarning::sole();
        $this->assertSame($this->first->id, $earning->instructor_id);
        $this->assertSame([2, 1], [$earning->recorded_count, $earning->live_count]);
        $this->assertSame(1, $this->first->notifications()->where('type', 'earning_added')->count());
        $this->assertEquals(round($fund - 100, 2), $service->fund($this->batch)['ready']);

        // a new payment can be shared at once, whatever the hold days are: the hold starts when it is settled
        PayoutSetting::forInstructors()->update(['hold_days' => 2]);
        $more = $this->sale('two@example.com');
        $now = $service->fund($this->batch);
        $this->assertEquals(round($fund - 100 + $more, 2), $now['ready']);
        $this->assertEquals(0.0, $now['on_hold']);

        $service->settle($this->admin, $this->batch, [$this->first->id => $now['ready'] - 50, $this->second->id => 50], 'Second part');
        $this->assertEquals(['ready' => 0.0, 'on_hold' => $now['ready']], array_intersect_key($service->fund($this->batch), ['ready' => 1, 'on_hold' => 1]));
        $this->assertSame(2, InstructorSettlement::count());

        // on hold for 2 days: earned, but not in their balance; the part settled with 0 hold days is
        $money = fn (Instructor $who) => array_intersect_key(app(PayoutService::class)->summary($who), ['earned' => 1, 'on_hold' => 1, 'available' => 1]);
        $this->assertEquals(['earned' => 50.0, 'on_hold' => 50.0, 'available' => 0.0], $money($this->second));
        $this->assertEquals(100.0, $money($this->first)['available']);
        $this->assertStringContainsString('will be in your balance on '.now()->addDays(2)->format('d M Y'), json_encode($this->second->notifications()->first()->data));
        $this->actingAsAdmin();
        $this->get(route('admin.batches.show', $this->batch))->assertOk()->assertSee('On hold until '.now()->addDays(2)->format('d M Y'));
        $this->get(route('admin.instructors.show', $this->second))->assertOk()->assertSeeInOrder(['Hold', 'Tk 50.00', 'Balance', 'Tk 0.00'])->assertSee('Until '.now()->addDays(2)->format('d M Y'));

        // changing the setting later doesn't move it; after 2 days it is theirs
        PayoutSetting::forInstructors()->update(['hold_days' => 30]);
        $this->travel(2)->days();
        $this->travel(1)->minutes();
        $this->assertEquals(['earned' => 50.0, 'on_hold' => 0.0, 'available' => 50.0], $money($this->second));
        $this->assertEquals(0.0, $service->fund($this->batch)['on_hold']);
    }

    public function test_the_batch_page_shows_the_fund_and_settles(): void
    {
        $fund = $this->sale('one@example.com');
        $this->actingAsAdmin();

        $this->get(route('admin.batches.show', $this->batch))->assertOk()
            ->assertSee('Instructor fund')->assertSee('Ready to share')->assertDontSee('Who taught')->assertDontSee('Add an instructor')
            ->assertSee($this->first->name)->assertSee('Payments into the fund')->assertSee('Settle the instructor fund', false);

        $this->post(route('admin.batch-settlements.store', $this->batch), ['shares' => [$this->first->id => $fund + 5], 'note' => 'Too much'])
            ->assertSessionHasErrors('shares');
        $this->post(route('admin.batch-settlements.store', $this->batch), ['shares' => [$this->first->id => 'abc'], 'note' => 'Bad'])
            ->assertSessionHasErrors('shares.'.$this->first->id);

        $this->post(route('admin.batch-settlements.store', $this->batch), ['shares' => [$this->first->id => 30]])
            ->assertSessionHasErrors(['note' => 'Write a note for this settlement.']);
        $this->post(route('admin.batch-settlements.store', $this->batch), ['shares' => [$this->first->id => 30, $this->second->id => 20], 'note' => 'December'])
            ->assertRedirect(route('admin.batches.show', $this->batch).'#fund')
            ->assertSessionHas('success', 'Tk 50 shared among 2 instructors.');
        $this->assertSame('December', InstructorSettlement::sole()->note);

        $this->get(route('admin.batches.show', $this->batch))->assertOk()->assertSee('December')->assertSee('Tk 30');
    }

    public function test_a_deleted_instructor_keeps_their_classes_but_gets_no_share(): void
    {
        $fund = $this->sale('one@example.com');
        $this->second->delete();
        $service = app(SettlementService::class);
        $counts = $service->classCounts($this->batch);

        $this->assertSame(1, $counts[$this->second->id]['classes']);                       // still listed
        $this->assertSame([$this->first->id => $fund], $service->suggest($fund, $counts));  // all to the others

        $this->actingAsAdmin();
        $this->get(route('admin.batches.show', $this->batch))->assertOk();
        $this->post(route('admin.batch-settlements.store', $this->batch), ['shares' => $service->suggest($fund, $counts), 'note' => 'All'])->assertSessionHasNoErrors();
        // and they can't be given a share by hand
        $this->post(route('admin.batch-settlements.store', $this->batch), ['shares' => [$this->second->id => 1], 'note' => 'X'])->assertSessionHasErrors('shares');
        $this->assertSame([$this->first->id], InstructorEarning::pluck('instructor_id')->all());
    }

    public function test_every_class_needs_an_instructor(): void
    {
        $this->actingAsAdmin();
        $class = BatchClassSchedule::where('batch_list_id', $this->batch->id)->firstOrFail();
        $data = ['course_module_items_id' => $class->course_module_items_id, 'class_start_time' => now()->addWeek()->format('Y-m-d\TH:i'), 'duration_minutes' => 60, 'status' => 'scheduled'];

        $this->post(route('admin.batch-classes.store', $this->batch), $data)->assertSessionHasErrors(['instructor_id' => 'Choose who teaches this class.']);
        $this->put(route('admin.batch-classes.update', $class), $data + ['instructor_id' => ''])->assertSessionHasErrors('instructor_id');

        $this->post(route('admin.batch-classes.store', $this->batch), $data + ['instructor_id' => $this->second->id])->assertSessionHasNoErrors();
        $this->assertSame($this->second->id, BatchClassSchedule::latest('id')->value('instructor_id'));
    }
}
