<?php

namespace App\Http\Controllers\Admin\Batch;

use App\Enums\AssignmentStatus;
use App\Enums\ClassStatus;
use App\Enums\ExamStatus;
use App\Enums\ItemType;
use App\Http\Controllers\Controller;
use App\Models\BatchAssignment;
use App\Models\BatchClassSchedule;
use App\Models\BatchExam;
use App\Models\ClassAttendance;
use App\Models\CourseModuleItem;
use App\Models\Enrollment;
use App\Services\Certificate\CertificateService;
use App\Services\Enrollment\AccessExtensionService;
use App\Services\Enrollment\CourseMap;
use App\Services\Enrollment\ProgressService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * One student in one batch (opened from the batch's Students tab): progress module by module with
 * excuse / undo, results, attendance, the access period with "Extend access", and the certificate.
 */
class EnrollmentController extends Controller
{
    public function __construct(private ProgressService $progress) {}

    /** GET enrollments/{enrollment} */
    public function show(Enrollment $enrollment, CertificateService $certificates): View
    {
        $enrollment->load([
            'student', 'course:id,title,slug,thumbnail', 'batch:id,name,code,start_date,course_list_id',
            'orderItem.order:id,order_no', 'orderItem.installments',
            'accessExtensions.extendedBy:id,name',
        ]);
        $map = CourseMap::for($enrollment);
        $map->loadNames();

        // progress: stage > module > item
        $stages = $map->stages()->map(fn ($stage) => [
            'stage' => $stage,
            'modules' => $map->modules($stage->id)->map(fn ($module) => [
                'module' => $module,
                'tally' => $map->tally($map->moduleItems($module->id)),
                'items' => $map->moduleItems($module->id)->map(fn (CourseModuleItem $item) => [
                    'item' => $item,
                    'title' => $map->title($item),
                    'done' => $map->isDone($item->id),
                    'excused' => $map->isExcused($item->id),
                    'row' => $map->progressRow($item->id),
                ]),
            ]),
        ]);

        // results: every exam (not cancelled) and assignment (given out) of the batch
        $results = $enrollment->results()->get();
        $work = BatchExam::where('batch_list_id', $enrollment->batch_list_id)->where('status', '!=', ExamStatus::Cancelled)->get()
            ->map(fn (BatchExam $e) => ['type' => 'exam', 'work' => $e, 'at' => $e->startsAt(), 'result' => $results->firstWhere('batchwise_exam_id', $e->id)])
            ->concat(BatchAssignment::where('batch_list_id', $enrollment->batch_list_id)->where('status', '!=', AssignmentStatus::Draft)->get()
                ->map(fn (BatchAssignment $a) => ['type' => 'assignment', 'work' => $a, 'at' => $a->due_at, 'result' => $results->firstWhere('batchwise_assignment_id', $a->id)]))
            ->sortBy(fn ($row) => $row['at']->timestamp)->values();

        // attendance: live classes that have started
        $marks = $enrollment->attendance()->get()->keyBy('class_schedule_id');
        $classes = BatchClassSchedule::where('batch_list_id', $enrollment->batch_list_id)
            ->where('status', '!=', ClassStatus::Cancelled)
            ->where('class_start_time', '<=', now())
            ->whereHas('item', fn ($q) => $q->where('item_type', ItemType::Live))
            ->with('item:id,objective,course_content_id', 'item.content:id,name')
            ->orderByDesc('class_start_time')
            ->get()
            ->map(fn (BatchClassSchedule $c) => [
                'class' => $c,
                'mark' => $marks->get($c->id),
                'status' => $marks->get($c->id)?->status ?? (now()->gt($c->endsAt()) ? 'absent' : 'ongoing'),
            ]);
        $attended = $classes->whereIn('status', [ClassAttendance::STATUS_PRESENT, ClassAttendance::STATUS_LATE])->count();
        $counted = $attended + $classes->where('status', 'absent')->count();

        $certificate = $enrollment->certificate()->with('student:id,name')->first();

        return view('admin.enrollments.show', [
            'enrollment' => $enrollment,
            'stages' => $stages,
            'work' => $work,
            'classes' => $classes,
            'attendancePercent' => $counted > 0 ? round($attended / $counted * 100) : null,
            'renewals' => $enrollment->renewals()->whereNotNull('renewed_until')->with('order:id,order_no,completed_at')->latest('id')->get(),
            'certificate' => $certificate,
            'certificateWaiting' => $certificate ? null : $certificates->waitingFor($enrollment),   // why not issued yet
        ]);
    }

    /** POST enrollments/{enrollment}/extend   { days | until, reason } */
    public function extend(Request $request, Enrollment $enrollment, AccessExtensionService $extensions): RedirectResponse
    {
        $data = $request->validate([
            'days' => ['nullable', 'integer', 'min:1', 'max:3650', 'required_without:until', 'prohibits:until'],
            'until' => ['nullable', 'date', 'after:today', 'required_without:days'],
            'reason' => ['required', 'string', 'max:255'],
        ], [
            'days.required_without' => 'Enter a number of days or choose a date.',
            'until.required_without' => 'Enter a number of days or choose a date.',
            'days.prohibits' => 'Enter either days or a date, not both.',
        ]);

        try {
            $extension = $extensions->extend(
                $enrollment,
                $request->user(),
                isset($data['days']) ? (int) $data['days'] : null,
                isset($data['until']) ? Carbon::parse($data['until']) : null,
                $data['reason'],
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Access extended to '.$extension->new_expires_at->format('d M Y, h:i A').'.');
    }

    /** POST enrollments/{enrollment}/items/{item}/excuse */
    public function excuse(Request $request, Enrollment $enrollment, CourseModuleItem $item): RedirectResponse
    {
        $this->assertVisible($enrollment, $item);
        $this->progress->excuse($enrollment, $item, $request->user());

        return back()->with('success', 'Item excused: it no longer counts against this student\'s progress.');
    }

    /** DELETE enrollments/{enrollment}/items/{item}/excuse */
    public function unexcuse(Enrollment $enrollment, CourseModuleItem $item): RedirectResponse
    {
        $this->assertVisible($enrollment, $item);
        $this->progress->unexcuse($enrollment, $item);

        return back()->with('success', 'Excuse removed: the item counts again.');
    }

    /** The item must be one of the course's items this student can see (not another course's, not hidden). */
    private function assertVisible(Enrollment $enrollment, CourseModuleItem $item): void
    {
        abort_unless(CourseMap::for($enrollment)->items()->contains('id', $item->id), 404);
    }
}
