<?php

namespace Tests\Feature;

use App\Enums\ItemType;
use App\Http\Middleware\EnsureAdminIsActive;
use App\Models\Admin;
use App\Models\Batch;
use App\Models\ClassAttendance;
use App\Models\Course;
use App\Models\CourseModuleItem;
use App\Models\Enrollment;
use App\Models\Instructor;
use App\Models\PaymentAccount;
use App\Models\PayoutSetting;
use App\Models\Student;
use App\Services\Checkout\CheckoutService;
use App\Services\Payment\PaymentService;
use App\Services\People\InstructorTeachingService;
use App\Services\Payout\SettlementService;
use Database\Seeders\BatchDemoSeeder;
use Database\Seeders\CourseDemoSeeder;
use Database\Seeders\DemoUsersSeeder;
use Database\Seeders\PaymentAccountDemoSeeder;
use Database\Seeders\UserTypeDeviceLimitSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * An instructor's Batches tab and batch drawer (admin): the batches they lead or taught in, their classes,
 * attendance and their money from each batch, counted like the rest of the admin.
 */
class InstructorTeachingTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;
    private Batch $batch;
    private Instructor $guest;   // taught classes here, doesn't lead it
    private Instructor $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([UserTypeDeviceLimitSeeder::class, DemoUsersSeeder::class, CourseDemoSeeder::class, BatchDemoSeeder::class, PaymentAccountDemoSeeder::class]);
        PayoutSetting::forInstructors()->update(['is_active' => true, 'commission_percent' => 40, 'hold_days' => 0]);
        $this->admin = Admin::firstOrFail();

        $course = Course::where('slug', 'graphic-design')->firstOrFail();
        $this->batch = Batch::where('course_list_id', $course->id)->orderBy('id')->firstOrFail();
        [$this->guest, $this->lead] = Instructor::orderBy('id')->take(2)->get()->all();
        $this->batch->update(['instructor_id' => $this->lead->id]);

        // guest: 2 recorded taught + 1 live held; lead: 1 live held, the rest not taught (future / cancelled)
        $item = fn (ItemType $type) => CourseModuleItem::whereIn('course_modules_id', $course->modules()->pluck('course_modules.id'))->where('item_type', $type)->value('id');
        $this->batch->classes()->each(fn ($class) => $class->delete());
        $add = fn (Instructor $who, ItemType $type, string $status, $at) => $this->batch->classes()->create([
            'course_module_items_id' => $item($type), 'class_start_time' => $at, 'duration_minutes' => 60, 'instructor_id' => $who->id, 'status' => $status,
        ]);
        $add($this->guest, ItemType::Recorded, 'scheduled', now()->subDays(3));
        $add($this->guest, ItemType::Recorded, 'held', now()->subDay());
        $this->guestLive = $add($this->guest, ItemType::Live, 'held', now()->subDays(2));
        $this->leadLive = $add($this->lead, ItemType::Live, 'held', now()->subDay());
        $add($this->lead, ItemType::Recorded, 'scheduled', now()->addDays(2));
        $add($this->lead, ItemType::Live, 'cancelled', now()->subDays(5));
    }

    private $guestLive;
    private $leadLive;

    /** A student buys this batch in full and the admin verifies it: they're enrolled and 40% goes to the fund. */
    private function enroll(string $email): Enrollment
    {
        $student = Student::create(['name' => 'Student', 'email' => $email, 'phone' => '0181'.random_int(1000000, 9999999), 'password' => 'secret123', 'status' => 'active', 'verified_at' => now(), 'verified_channel' => 'email']);
        $order = app(CheckoutService::class)->checkout($student, null, [['course_id' => $this->batch->course_list_id, 'batch_id' => $this->batch->id, 'payment_plan' => 'full']], null);
        $due = $order->items->first()->installments->sole();
        $payment = app(PaymentService::class)->submit($student, $order->id, [$due->id], [
            'amount' => (float) $due->amount, 'method' => 'mfs', 'trx_id' => 'TRX'.random_int(10000, 99999), 'payment_account_id' => PaymentAccount::where('method', 'mfs')->value('id'), 'sender_account' => '01812345678',
        ]);
        app(PaymentService::class)->verify($this->admin, $payment);

        return Enrollment::where('student_id', $student->id)->sole();
    }

    private function row(Instructor $instructor): ?array
    {
        return collect(app(InstructorTeachingService::class)->batches($instructor)['batches'])->firstWhere('batch.id', $this->batch->id);
    }

    public function test_batches_count_classes_attendance_and_money_like_the_rest_of_the_admin(): void
    {
        $one = $this->enroll('one@example.com');
        $two = $this->enroll('two@example.com');
        // guest's live class: 1 of 2 came; lead's: one late (counts) and one excused (leaves the count)
        ClassAttendance::create(['enrollment_id' => $one->id, 'class_schedule_id' => $this->guestLive->id, 'status' => ClassAttendance::STATUS_PRESENT]);
        ClassAttendance::create(['enrollment_id' => $one->id, 'class_schedule_id' => $this->leadLive->id, 'status' => ClassAttendance::STATUS_LATE]);
        ClassAttendance::create(['enrollment_id' => $two->id, 'class_schedule_id' => $this->leadLive->id, 'status' => ClassAttendance::STATUS_EXCUSED]);
        app(SettlementService::class)->settle($this->admin, $this->batch, [$this->guest->id => 100.50, $this->lead->id => 50], 'December share');

        $guest = $this->row($this->guest);
        $this->assertFalse($guest['lead']);
        $this->assertSame([2, 3, 3, 2, 1, 50, 100.5], [$guest['students'], $guest['classes'], $guest['taught'], $guest['recorded'], $guest['live'], $guest['attendance'], $guest['earned']]);

        $lead = $this->row($this->lead);
        $this->assertTrue($lead['lead']);
        // not cancelled: the live held + the future recorded; taught: only the live held; attendance 1 of (2 - 1 excused)
        $this->assertSame([2, 2, 1, 0, 1, 100, 50.0], [$lead['students'], $lead['classes'], $lead['taught'], $lead['recorded'], $lead['live'], $lead['attendance'], $lead['earned']]);

        // a deleted batch's classes don't count in the attendance (it can never pass 100%)
        $this->batch->delete();
        $this->assertNull(app(InstructorTeachingService::class)->batches($this->guest)['summary']['attendance']);
        $this->batch->restore();

        // someone who neither leads nor taught here doesn't get this batch
        $other = Instructor::create(['name' => 'Other', 'email' => 'other@example.com', 'password' => 'Password@123']);
        $this->assertNull($this->row($other));
        $this->assertSame(0, app(InstructorTeachingService::class)->batches($other)['summary']['batches']);
    }

    public function test_the_tab_and_the_drawer(): void
    {
        $one = $this->enroll('one@example.com');
        $two = $this->enroll('two@example.com');
        ClassAttendance::create(['enrollment_id' => $one->id, 'class_schedule_id' => $this->guestLive->id, 'status' => ClassAttendance::STATUS_PRESENT]);
        $this->withoutMiddleware([ValidateCsrfToken::class, EnsureAdminIsActive::class]);
        $this->actingAs($this->admin, 'web');
        $drawer = route('admin.instructors.batch', [$this->guest, $this->batch]);

        $this->get(route('admin.instructors.show', $this->guest))->assertOk()
            ->assertSee('Students taught')->assertSee($this->batch->name)->assertSee('Guest')
            ->assertSee(str_replace('/', '\\/', $drawer), false);                     // the row opens the drawer (a JS string)

        $this->get($drawer)->assertOk()
            ->assertSee('Their classes (3)')->assertSee('1 / 2')->assertSee('(50%)')      // their live class: 1 of 2 came
            ->assertDontSee('Exams')->assertDontSee('Assignments')                     // the batch's, not the instructor's
            ->assertSee(route('admin.batches.show', $this->batch))
            ->assertDontSee('<html', false);                                            // only the drawer's HTML

        $other = Instructor::create(['name' => 'Other', 'email' => 'other@example.com', 'password' => 'Password@123']);
        $this->get(route('admin.instructors.batch', [$other, $this->batch]))->assertNotFound();
    }
}
