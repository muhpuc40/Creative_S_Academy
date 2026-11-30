<?php

namespace App\Http\Controllers\Admin\Batch;

use App\Enums\ClassStatus;
use App\Enums\ItemType;
use App\Http\Controllers\Controller;
use App\Models\BatchClassSchedule;
use App\Models\ClassAttendance;
use App\Models\Enrollment;
use App\Models\Student;
use App\Services\Enrollment\AttendanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Batch > Class schedule > Attendance: every student of the batch at one live class. Filled by the
 * Join link (present / late); the admin can set present, late, excused or absent by hand.
 * No record once the class is over = absent.
 */
class AttendanceController extends Controller
{
    private const PER_PAGE = 50;

    public function __construct(private AttendanceService $attendance) {}

    /** GET batch-classes/{schedule}/attendance */
    public function show(Request $request, BatchClassSchedule $schedule): View
    {
        $schedule->load(['item.module:id,title', 'item.content:id,name', 'batch:id,name,code', 'instructor:id,name']);
        abort_unless($schedule->item?->item_type === ItemType::Live, 404);

        $request->validate([
            'filter' => ['nullable', Rule::in(['all', ...ClassAttendance::STATUSES])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = $request->input('filter', 'all');
        $ended = now()->gt($schedule->endsAt());

        $forClass = fn ($q) => $q->where('class_schedule_id', $schedule->id);   // eager load and whereDoesntHave: no type on $q
        $students = Enrollment::query()
            ->where('batch_list_id', $schedule->batch_list_id)
            ->with(['student:id,name,email,phone,avatar', 'attendance' => $forClass, 'attendance.markedBy:id,name'])
            ->when($request->filled('q'), function (Builder $q) use ($request) {
                $term = '%'.trim($request->input('q')).'%';
                $q->whereHas('student', fn (Builder $s) => $s->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term));
            })
            ->when($filter === ClassAttendance::STATUS_ABSENT, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereHas('attendance', fn (Builder $a) => $a->where('class_schedule_id', $schedule->id)->where('status', ClassAttendance::STATUS_ABSENT))
                ->orWhereDoesntHave('attendance', $forClass)))
            ->when(!in_array($filter, ['all', ClassAttendance::STATUS_ABSENT], true), fn (Builder $q) => $q
                ->whereHas('attendance', fn (Builder $a) => $a->where('class_schedule_id', $schedule->id)->where('status', $filter)))
            ->orderBy(Student::select('name')->whereColumn('students.id', 'enrolled_user_list.student_id'))
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $total = Enrollment::where('batch_list_id', $schedule->batch_list_id)->count();
        $byStatus = ClassAttendance::where('class_schedule_id', $schedule->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $counts = collect(ClassAttendance::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($byStatus[$s] ?? 0)])->all();
        $noRecord = max(0, $total - $byStatus->sum());

        return view('admin.batches.attendance', [
            'class' => $schedule,
            'students' => $students,
            'counts' => $counts,
            'noRecord' => $noRecord,   // absent once the class is over
            'total' => $total,
            'filter' => $filter,
            'started' => now()->gte($schedule->class_start_time),
            'ended' => $ended,
        ]);
    }

    /** PUT batch-classes/{schedule}/attendance/{enrollment}   { status } */
    public function mark(Request $request, BatchClassSchedule $schedule, Enrollment $enrollment): RedirectResponse
    {
        abort_unless((int) $enrollment->batch_list_id === (int) $schedule->batch_list_id && $schedule->item?->item_type === ItemType::Live, 404);

        $status = $request->validate(['status' => ['required', Rule::in(ClassAttendance::STATUSES)]])['status'];

        if ($schedule->status === ClassStatus::Cancelled) {
            return back()->with('error', 'This class was cancelled.');
        }
        if (!$this->attendance->canMark($schedule, $status)) {
            return back()->with('error', 'Present, late and absent can be marked once the class has started.');
        }

        $this->attendance->mark($enrollment, $schedule, $status, $request->user());

        return back()->with('success', ($enrollment->student?->name ?? 'Student').' marked '.$status.'.');
    }
}
