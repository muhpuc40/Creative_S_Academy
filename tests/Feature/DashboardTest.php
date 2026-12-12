<?php

namespace Tests\Feature;

use App\Enums\ItemType;
use App\Models\Admin;
use App\Models\Batch;
use App\Models\BatchAssignment;
use App\Models\BatchClassSchedule;
use App\Models\BatchExam;
use App\Models\Course;
use App\Models\CourseModuleItem;
use App\Models\Student;
use App\Services\Checkout\CheckoutService;
use App\Services\Payment\PaymentService;
use Database\Seeders\BatchDemoSeeder;
use Database\Seeders\CourseDemoSeeder;
use Database\Seeders\DemoUsersSeeder;
use Database\Seeders\FileTypeSeeder;
use Database\Seeders\PaymentAccountDemoSeeder;
use Database\Seeders\UserTypeDeviceLimitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** GET student/dashboard: the home page's courses with upcoming live classes, exams and open assignments. */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;
    private Batch $batch;
    private BatchClassSchedule $class;
    private BatchExam $exam;
    private BatchAssignment $assignment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([UserTypeDeviceLimitSeeder::class, FileTypeSeeder::class, DemoUsersSeeder::class, CourseDemoSeeder::class, BatchDemoSeeder::class, PaymentAccountDemoSeeder::class]);

        $course = Course::where('slug', 'full-stack-web-development')->firstOrFail();
        $this->batch = Batch::where('course_list_id', $course->id)->firstOrFail();
        $this->student = $this->makeStudent('learner@example.com', '01899999999');
        $order = app(CheckoutService::class)->checkout($this->student, null, [['course_id' => $course->id, 'batch_id' => $this->batch->id, 'payment_plan' => 'installment']], null);
        $first = $order->items()->first()->installments()->orderBy('sequence')->first();
        $payment = app(PaymentService::class)->submit($this->student, $order->id, [$first->id], ['amount' => (float) $first->amount, 'method' => 'mfs', 'trx_id' => 'QA123456']);
        app(PaymentService::class)->verify(Admin::firstOrFail(), $payment);

        // the first module (paid for): its live class, exam and assignment, all in the past to start with
        $module = $course->modules()->where('course_modules.is_active', true)->orderBy('course_modules.id')->first();
        $items = CourseModuleItem::where('course_modules_id', $module->id)->get();
        $item = fn (ItemType $type) => $items->firstWhere('item_type', $type);
        BatchClassSchedule::where('batch_list_id', $this->batch->id)->update(['class_start_time' => now()->subWeek()]);
        BatchExam::where('batch_list_id', $this->batch->id)->update(['exam_date' => now()->subWeek()->toDateString(), 'start_time' => '10:00', 'duration_minutes' => 60]);
        BatchAssignment::where('batch_list_id', $this->batch->id)->update(['assigned_at' => now()->subWeeks(2), 'due_at' => now()->subWeek(), 'allow_late' => false]);

        $this->class = BatchClassSchedule::where('batch_list_id', $this->batch->id)->where('course_module_items_id', $item(ItemType::Live)->id)->firstOrFail();
        $this->exam = BatchExam::where('batch_list_id', $this->batch->id)->where('course_module_items_id', $item(ItemType::Exam)->id)->firstOrFail();
        $this->assignment = BatchAssignment::where('batch_list_id', $this->batch->id)->where('course_module_items_id', $item(ItemType::Assignment)->id)->firstOrFail();
    }

    private function makeStudent(string $email, string $phone): Student
    {
        return Student::create(['name' => 'S '.$phone, 'email' => $email, 'phone' => $phone, 'password' => 'secret123', 'status' => 'active', 'verified_at' => now(), 'verified_channel' => 'email']);
    }

    private function dashboard(?Student $student = null): array
    {
        $this->app['auth']->forgetGuards();
        $token = ($student ?? $this->student)->createToken('t')->plainTextToken;

        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])
            ->getJson('/api/v1/student/dashboard')->assertOk()->json('data.courses');
    }

    public function test_a_new_course_shows_where_to_start_and_nothing_due(): void
    {
        [$course] = $this->dashboard();

        $this->assertSame('full-stack-web-development', $course['course']['slug']);
        $this->assertFalse($course['started']);
        $this->assertNotNull($course['continue']['module']['id']);
        $this->assertSame([[], [], []], [$course['classes'], $course['exams'], $course['assignments']]);
    }

    public function test_upcoming_classes_exams_and_open_assignments_are_listed(): void
    {
        $this->class->update(['class_start_time' => now()->addHour(), 'duration_minutes' => 60, 'status' => 'scheduled']);
        $start = now()->addDays(2);
        $this->exam->update(['exam_date' => $start->toDateString(), 'start_time' => '10:00', 'status' => 'scheduled']);
        $this->assignment->update(['assigned_at' => now()->subDay(), 'due_at' => now()->addDays(3), 'status' => 'published']);

        [$course] = $this->dashboard();

        $this->assertSame([$this->class->id], array_column($course['classes'], 'id'));
        $this->assertFalse($course['classes'][0]['can_join_now']);   // opens 15 minutes before
        $this->assertSame($this->class->course_module_items_id, $course['classes'][0]['item_id']);
        $this->assertSame([$this->exam->id], array_column($course['exams'], 'id'));
        $this->assertSame([$this->assignment->id], array_column($course['assignments'], 'id'));
        $this->assertTrue($course['assignments'][0]['can_submit']);
        $this->assertNotNull($course['assignments'][0]['module']['id']);
    }

    public function test_cancelled_ended_and_closed_ones_are_left_out(): void
    {
        $this->class->update(['class_start_time' => now()->addHour(), 'status' => 'cancelled']);
        $this->exam->update(['exam_date' => now()->addDay()->toDateString(), 'start_time' => '10:00', 'status' => 'cancelled']);
        $this->assignment->update(['assigned_at' => now()->subDays(5), 'due_at' => now()->subDay(), 'allow_late' => false, 'status' => 'published']);
        $this->assertSame([[], [], []], array_values(array_intersect_key($this->dashboard()[0], array_flip(['classes', 'exams', 'assignments']))));

        // late work allowed: still open
        $this->assignment->update(['allow_late' => true]);
        $this->assertCount(1, $this->dashboard()[0]['assignments']);

        // a live class is listed until it ends
        $this->class->update(['class_start_time' => now()->subMinutes(30), 'duration_minutes' => 60, 'status' => 'scheduled']);
        $this->assertCount(1, $this->dashboard()[0]['classes']);
        $this->class->update(['class_start_time' => now()->subMinutes(90)]);
        $this->assertCount(0, $this->dashboard()[0]['classes']);
    }

    public function test_only_my_own_courses(): void
    {
        $this->assertSame([], $this->dashboard($this->makeStudent('other@example.com', '01811111111')));
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->getJson('/api/v1/student/dashboard', ['Accept' => 'application/json'])->assertUnauthorized();
    }
}
