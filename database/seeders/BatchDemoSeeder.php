<?php

namespace Database\Seeders;

use App\Models\Batch;
use App\Models\Course;
use App\Models\CourseContent;
use App\Models\CourseModuleItem;
use App\Models\Instructor;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Batches, class schedule, exams and assignments (run CourseDemoSeeder first).
 *   php artisan db:seed --class=BatchDemoSeeder
 *
 * One running batch per course, started 10 days ago, no enroll deadline (always open).
 * Live class, recorded class and exam are already held; the assignment is still open.
 */
class BatchDemoSeeder extends Seeder
{
    private array $instructors = [];
    /** next number for each code prefix */
    private array $codeCount = [];

    public function run(): void
    {
        if (Batch::withTrashed()->exists() || ! Course::exists()) {
            return;
        }

        $this->instructors = Instructor::orderBy('id')->pluck('id')->all();
        if (! $this->instructors) {
            $this->instructors = [Instructor::create(['name' => 'Demo Instructor', 'email' => 'demo.instructor@example.com', 'password' => 'Password@123'])->id];
        }

        // slug => seats
        $plan = ['graphic-design' => 30, 'full-stack-web-development' => 40];

        foreach ($plan as $slug => $seats) {
            $course = Course::where('slug', $slug)->first();
            if (! $course) {
                continue;
            }
            $batch = Batch::create([
                'course_list_id' => $course->id,
                'name' => 'Batch 1',
                'code' => $this->code($course),
                'instructor_id' => $this->instructors[$course->id % count($this->instructors)],
                'start_date' => $this->day(-10),
                'approx_end_date' => $this->day(120),
                'seat_limit' => $seats,
                'status' => 'running',
                'is_active' => true,
            ]);

            $this->schedule($batch, $course);
        }
    }

    private function day(int $days): Carbon
    {
        return now()->addDays($days)->startOfDay();
    }

    /** FSW-1, FSW-2 ... from the course title initials. */
    private function code(Course $course): string
    {
        $prefix = collect(preg_split('/\s+/', preg_replace('/[^A-Za-z ]/', '', $course->title)))
            ->filter()->map(fn ($w) => strtoupper($w[0]))->take(3)->implode('');
        $prefix = str_pad($prefix, 2, 'X');
        $this->codeCount[$prefix] = ($this->codeCount[$prefix] ?? 0) + 1;

        return $prefix.'-'.$this->codeCount[$prefix];
    }

    /** Classes, exams and assignments for every module of the course. */
    private function schedule(Batch $batch, Course $course): void
    {
        $moduleIds = $course->modules()->where('course_modules.is_active', true)->orderBy('course_modules.id')->pluck('course_modules.id');
        $items = CourseModuleItem::whereIn('course_modules_id', $moduleIds)->where('is_active', true)->get()->groupBy('course_modules_id');

        $start = Carbon::parse($batch->start_date);
        $day = 0;
        $platforms = ['zoom', 'meet', 'other'];

        foreach ($moduleIds as $m => $moduleId) {
            $moduleItems = $items[$moduleId] ?? collect();
            $live = $moduleItems->firstWhere('item_type.value', 'live');
            $recorded = $moduleItems->firstWhere('item_type.value', 'recorded');
            $exam = $moduleItems->firstWhere('item_type.value', 'exam');
            $assignment = $moduleItems->firstWhere('item_type.value', 'assignment');

            // live class
            if ($live) {
                $time = $start->copy()->addDays($day += 3)->setTime(20, 0);
                $status = $time->isPast() ? 'held' : 'scheduled';
                $class = $batch->classes()->create([
                    'course_module_items_id' => $live->id, 'class_start_time' => $time,
                    'instructor_id' => $batch->instructor_id, 'status' => $status,
                ]);
                $isHeld = $status === 'held';
                $recording = $isHeld ? CourseContent::create([
                    'name' => "Recording: {$batch->code} class ".($m + 1),
                    'url' => "https://example.com/recordings/{$batch->code}-".($m + 1).'.mp4',
                ]) : null;
                $class->liveInfo()->create([
                    'batch_list_id' => $batch->id, 'platform' => $platforms[$m % 3],
                    'meeting_url' => 'https://meet.google.com/demo-'.strtolower($batch->code).'-'.$m,
                    'is_started' => $isHeld, 'recording_content_id' => $recording?->id,
                ]);
            }

            // recorded class (no live link)
            if ($recorded) {
                $batch->classes()->create([
                    'course_module_items_id' => $recorded->id, 'class_start_time' => $start->copy()->addDays($day += 1)->setTime(9, 0),
                    'duration_minutes' => 60, 'instructor_id' => $batch->instructor_id, 'status' => $start->copy()->addDays($day)->isPast() ? 'held' : 'scheduled',
                ]);
            }

            // exam
            if ($exam) {
                $date = $start->copy()->addDays($day += 2);
                $over = $date->isPast();
                $batch->exams()->create([
                    'course_module_items_id' => $exam->id, 'title' => 'Exam: '.$exam->objective,
                    'exam_date' => $date, 'start_time' => '10:00', 'duration_minutes' => 60, 'total_marks' => 50, 'pass_marks' => 20,
                    'instruction' => 'Bring your own laptop. No mobile phone allowed.',
                    'status' => $over ? 'finished' : 'scheduled',
                    'result_published_at' => $over ? $date->copy()->addDay() : null,
                ]);
            }

            // assignment
            if ($assignment) {
                $assigned = $start->copy()->addDays($day)->setTime(12, 0);
                $due = $assigned->copy()->addDays(5);
                $batch->assignments()->create([
                    'course_module_items_id' => $assignment->id, 'title' => 'Assignment: '.$assignment->objective,
                    'instruction' => 'Upload your work as a zip file or a GitHub link.',
                    'assigned_at' => $assigned, 'due_at' => $due, 'total_marks' => 20,
                    'allow_late' => $m % 2 === 1,
                    'status' => $due->isPast() ? 'closed' : ($assigned->isPast() || $m === 0 ? 'published' : 'draft'),
                ]);
            }
        }
    }
}
