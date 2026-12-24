<?php

namespace App\Services\People;

use App\Enums\BatchStatus;
use App\Enums\ClassStatus;
use App\Enums\ItemType;
use App\Models\Batch;
use App\Models\BatchClassSchedule;
use App\Models\ClassAttendance;
use App\Models\Enrollment;
use App\Models\Instructor;
use App\Models\InstructorEarning;
use Illuminate\Support\Collection;

/**
 * What an instructor teaches, for their admin page (Batches tab and its batch drawer).
 *
 * Their batches = the ones they LEAD (batch_list.instructor_id) + the ones where they TAUGHT a class (a guest:
 * batchwise_class_schedule.instructor_id). The counts use the same rules as the rest of the admin:
 *   classes taught   recorded classes that have started + live classes held, never cancelled ones
 *                    (what the batch's Instructor fund counts: SettlementService::classCounts)
 *   attendance       present + late in their live classes that are over and weren't cancelled, out of the batch's
 *                    students minus the excused ones (the batch's Students tab counts it the same way)
 */
class InstructorTeachingService
{
    private const ATTENDED = [ClassAttendance::STATUS_PRESENT, ClassAttendance::STATUS_LATE];

    /**
     * The Batches tab: summary cards + one row per batch (running first, then upcoming, then the rest, newest first).
     *
     * @return array{summary: array<string, int|float|null>, batches: Collection<int, array<string, mixed>>}
     */
    public function batches(Instructor $instructor): array
    {
        $classes = $this->classes($instructor);   // all their classes, any batch
        $batches = Batch::query()
            ->with('course:id,title')
            ->where(fn ($q) => $q->where('instructor_id', $instructor->id)->orWhereIn('id', $classes->pluck('batch_list_id')->unique()))
            ->get();

        $ids = $batches->pluck('id');
        $students = Enrollment::query()->whereIn('batch_list_id', $ids)
            ->selectRaw('batch_list_id, count(distinct student_id) as total')
            ->groupBy('batch_list_id')->pluck('total', 'batch_list_id');
        $attendance = $this->attendance($classes, $students);
        $earned = InstructorEarning::query()->where('instructor_id', $instructor->id)
            ->selectRaw('batch_list_id, sum(amount) as total')
            ->groupBy('batch_list_id')->pluck('total', 'batch_list_id');

        $order = [BatchStatus::Running->value => 0, BatchStatus::Upcoming->value => 1];
        $rows = $batches->map(function (Batch $batch) use ($instructor, $classes, $students, $attendance, $earned) {
            $theirs = $classes->where('batch_list_id', $batch->id);
            $taught = $theirs->filter(fn ($c) => $this->wasTaught($c));

            return [
                'batch' => $batch,
                'lead' => $batch->instructor_id === $instructor->id,
                'students' => (int) ($students[$batch->id] ?? 0),
                'classes' => $theirs->where('status', '!=', ClassStatus::Cancelled)->count(),
                'recorded' => $taught->where('type', ItemType::Recorded->value)->count(),
                'live' => $taught->where('type', ItemType::Live->value)->count(),
                'taught' => $taught->count(),
                'attendance' => $this->percent($attendance->whereIn('class', $theirs->pluck('id'))),
                'earned' => round((float) ($earned[$batch->id] ?? 0), 2),
            ];
        })->sortBy([
            fn ($a, $b) => ($order[$a['batch']->status->value] ?? 2) <=> ($order[$b['batch']->status->value] ?? 2),
            fn ($a, $b) => $b['batch']->start_date <=> $a['batch']->start_date,
        ])->values();

        return [
            'summary' => [
                'batches' => $rows->count(),
                'running' => $rows->filter(fn ($r) => $r['batch']->status === BatchStatus::Running)->count(),
                'students' => Enrollment::query()->whereIn('batch_list_id', $ids)->distinct()->count('student_id'),
                'taught' => $rows->sum('taught'),
                'attendance' => $this->percent($attendance),
            ],
            'batches' => $rows,
        ];
    }

    /**
     * The batch drawer: this instructor in one batch (their classes and their money from it). Exams and assignments
     * aren't here: they belong to the batch, not to an instructor. Null when they neither lead it nor taught a class in it.
     *
     * @return array<string, mixed>|null
     */
    public function batch(Instructor $instructor, Batch $batch): ?array
    {
        $theirs = BatchClassSchedule::query()
            ->where('batch_list_id', $batch->id)->where('instructor_id', $instructor->id)
            ->with(['item.module:id,title', 'item.content:id,name', 'liveInfo:id,class_schedule_id,recording_content_id'])
            ->orderBy('class_start_time')->get();
        $lead = $batch->instructor_id === $instructor->id;
        if (! $lead && $theirs->isEmpty()) {
            return null;
        }

        $batch->load('course:id,title');
        $students = Enrollment::query()->where('batch_list_id', $batch->id)->distinct()->count('student_id');
        $counts = $theirs->map(fn ($c) => (object) ['id' => $c->id, 'batch_list_id' => $batch->id, 'type' => $c->item?->item_type?->value,
            'status' => $c->status, 'start' => $c->class_start_time, 'end' => $c->endsAt()]);
        $attendance = $this->attendance($counts, collect([$batch->id => $students]))->keyBy('class');

        // the whole batch's progress: classes done (recorded started / live held) of all its classes
        $all = $this->classRows(BatchClassSchedule::query()->where('batch_list_id', $batch->id));

        return [
            'batch' => $batch,
            'lead' => $lead,
            'students' => $students,
            'done' => $all->filter(fn ($c) => $this->wasTaught($c))->count(),
            'total' => $all->where('status', '!=', ClassStatus::Cancelled)->count(),
            'classes' => $theirs->map(fn (BatchClassSchedule $class) => [
                'class' => $class,
                'live' => $class->item?->item_type === ItemType::Live,
                'attendance' => $attendance->get($class->id),
            ]),
            'earnings' => InstructorEarning::query()
                ->where('instructor_id', $instructor->id)->where('batch_list_id', $batch->id)
                ->with('settlement:id,note,settled_by,created_at', 'settlement.settledBy:id,name')
                ->latest('id')->get(),
        ];
    }

    /** Their classes (any batch): id, batch, type, status, start, end; the class type comes from its course item. */
    private function classes(Instructor $instructor): Collection
    {
        return $this->classRows(BatchClassSchedule::query()->where('batchwise_class_schedule.instructor_id', $instructor->id)->whereHas('batch'));   // not deleted batches
    }

    private function classRows($query): Collection
    {
        return $query->join('course_module_items as item', 'item.id', '=', 'batchwise_class_schedule.course_module_items_id')
            ->get(['batchwise_class_schedule.id', 'batchwise_class_schedule.batch_list_id', 'batchwise_class_schedule.status',
                'batchwise_class_schedule.class_start_time', 'batchwise_class_schedule.duration_minutes', 'item.item_type as type'])
            ->map(fn (BatchClassSchedule $c) => (object) [
                'id' => $c->id, 'batch_list_id' => $c->batch_list_id, 'type' => $c->type, 'status' => $c->status,
                'start' => $c->class_start_time, 'end' => $c->endsAt(),
            ]);
    }

    /** Taught = a recorded class that has started, or a live class marked held (cancelled never counts). */
    private function wasTaught(object $class): bool
    {
        return $class->status !== ClassStatus::Cancelled && match ($class->type) {
            ItemType::Recorded->value => $class->start->lte(now()),
            ItemType::Live->value => $class->status === ClassStatus::Held,
            default => false,
        };
    }

    /**
     * Attendance of the given classes' ended live ones: per class {class, attended, possible}, where possible =
     * the batch's students minus those excused from that class.
     *
     * @param  Collection<int|string, int>  $students  batch id => students
     */
    private function attendance(Collection $classes, Collection $students): Collection
    {
        $ended = $classes->filter(fn ($c) => $c->type === ItemType::Live->value && $c->status !== ClassStatus::Cancelled && now()->gt($c->end));
        if ($ended->isEmpty()) {
            return collect();
        }
        $marks = ClassAttendance::query()->whereIn('class_schedule_id', $ended->pluck('id'))
            ->selectRaw("class_schedule_id, sum(case when status in ('".implode("','", self::ATTENDED)."') then 1 else 0 end) as attended, sum(case when status = ? then 1 else 0 end) as excused", [ClassAttendance::STATUS_EXCUSED])
            ->groupBy('class_schedule_id')->get()->keyBy('class_schedule_id');

        return $ended->map(fn ($c) => [
            'class' => $c->id,
            'attended' => (int) ($marks[$c->id]->attended ?? 0),
            'possible' => max(0, (int) ($students[$c->batch_list_id] ?? 0) - (int) ($marks[$c->id]->excused ?? 0)),
        ])->values();
    }

    /** attended / possible as a whole percent, or null when there is nothing to count yet */
    private function percent(Collection $attendance): ?int
    {
        $possible = $attendance->sum('possible');

        return $possible > 0 ? (int) round($attendance->sum('attended') / $possible * 100) : null;
    }
}
