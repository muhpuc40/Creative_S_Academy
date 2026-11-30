<?php

namespace App\Http\Controllers\Admin\Batch;

use App\Http\Controllers\Controller;
use App\Models\BatchAssignment;
use App\Models\BatchExam;
use App\Models\Enrollment;
use App\Models\EnrollmentResult;
use App\Models\Student;
use App\Services\Enrollment\GradingService;
use App\Support\PrivateFile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Batch > Assignments > Submissions and Batch > Exams > Answers & marks: every student of the
 * batch with their file, and the marking. One page design for both.
 */
class SubmissionController extends Controller
{
    private const PER_PAGE = 50;

    public function __construct(private GradingService $grading) {}

    /** GET batch-assignments/{assignment}/submissions */
    public function assignment(Request $request, BatchAssignment $assignment): View
    {
        return $this->page($request, $assignment);
    }

    /** GET batch-exams/{exam}/answers */
    public function exam(Request $request, BatchExam $exam): View
    {
        return $this->page($request, $exam);
    }

    /** PATCH results/{result}/grade   { marks, feedback } */
    public function grade(Request $request, EnrollmentResult $result): RedirectResponse
    {
        $work = $result->type === EnrollmentResult::TYPE_EXAM ? $result->exam : $result->assignment;
        abort_unless($work && $result->submitted_at, 404);

        $data = $request->validate([
            'marks' => ['required', 'numeric', 'min:0', 'max:'.$work->total_marks],
            'feedback' => ['nullable', 'string', 'max:2000'],
        ], [], ['marks' => 'marks']);

        try {
            $this->grading->grade($result, (float) $data['marks'], $data['feedback'] ?? null, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Marks saved for '.($result->enrollment?->student?->name ?? 'the student').'.');
    }

    /** GET results/{result}/file: the student's submitted file (private, admins only) */
    public function file(EnrollmentResult $result): BinaryFileResponse
    {
        $name = $result->enrollment?->student?->name ?? 'student';

        return PrivateFile::response($result->file_path, $name.' '.(pathinfo((string) $result->file_name, PATHINFO_FILENAME) ?: 'answer'));
    }

    /** POST batch-exams/{exam}/absent/{enrollment} */
    public function absent(Request $request, BatchExam $exam, Enrollment $enrollment): RedirectResponse
    {
        abort_unless((int) $enrollment->batch_list_id === (int) $exam->batch_list_id, 404);

        $result = $this->grading->markAbsent($enrollment, $exam, $request->user());

        return match ($result) {
            'not_closed' => back()->with('error', 'The exam is still taking answers.'),
            'submitted' => back()->with('error', 'This student has sent an answer.'),
            default => back()->with('success', 'Marked absent.'),
        };
    }

    /** POST batch-exams/{exam}/absent-all: everyone without an answer */
    public function absentAll(Request $request, BatchExam $exam): RedirectResponse
    {
        if (!$this->grading->examClosed($exam)) {
            return back()->with('error', 'The exam is still taking answers.');
        }

        $count = $this->grading->markAllAbsent($exam, $request->user());

        return back()->with('success', $count ? "{$count} ".str('student')->plural($count).' marked absent.' : 'Everyone has an answer or a mark already.');
    }

    /** DELETE results/{result}/absent */
    public function undoAbsent(EnrollmentResult $result): RedirectResponse
    {
        abort_unless($result->status === EnrollmentResult::STATUS_ABSENT, 404);

        $this->grading->undoAbsent($result);

        return back()->with('success', 'Absent mark removed.');
    }

    private function page(Request $request, BatchAssignment|BatchExam $work): View
    {
        $isExam = $work instanceof BatchExam;
        $column = $isExam ? 'batchwise_exam_id' : 'batchwise_assignment_id';
        $filters = $isExam ? ['all', 'to_mark', 'graded', 'absent', 'missing'] : ['all', 'to_mark', 'graded', 'missing'];

        $request->validate([
            'filter' => ['nullable', Rule::in($filters)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = $request->input('filter', 'all');
        $work->load(['batch:id,name,code,course_list_id', 'item.module:id,title']);

        // used both to eager load (a relation) and in whereHas (a query): no type on $q
        $resultOf = fn ($q) => $q->where($column, $work->id);
        $withStatus = fn (string $status) => fn ($q) => $q->where($column, $work->id)->where('status', $status);

        $students = Enrollment::query()
            ->where('batch_list_id', $work->batch_list_id)
            ->with(['student:id,name,email,phone,avatar', 'results' => $resultOf, 'results.gradedBy:id,name'])
            ->when($request->filled('q'), function (Builder $q) use ($request) {
                $term = '%'.trim($request->input('q')).'%';
                $q->whereHas('student', fn (Builder $s) => $s->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term));
            })
            ->when($filter === 'to_mark', fn (Builder $q) => $q->whereHas('results', $withStatus(EnrollmentResult::STATUS_SUBMITTED)))
            ->when($filter === 'graded', fn (Builder $q) => $q->whereHas('results', $withStatus(EnrollmentResult::STATUS_GRADED)))
            ->when($filter === 'absent', fn (Builder $q) => $q->whereHas('results', $withStatus(EnrollmentResult::STATUS_ABSENT)))
            ->when($filter === 'missing', fn (Builder $q) => $q->whereDoesntHave('results', $resultOf))
            ->orderBy(Student::select('name')->whereColumn('students.id', 'enrolled_user_list.student_id'))
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $total = Enrollment::where('batch_list_id', $work->batch_list_id)->count();
        $byStatus = EnrollmentResult::where($column, $work->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $counts = [
            'students' => $total,
            'to_mark' => (int) ($byStatus[EnrollmentResult::STATUS_SUBMITTED] ?? 0),
            'graded' => (int) ($byStatus[EnrollmentResult::STATUS_GRADED] ?? 0),
            'absent' => (int) ($byStatus[EnrollmentResult::STATUS_ABSENT] ?? 0),
            'late' => EnrollmentResult::where($column, $work->id)->where('is_late', true)->count(),
        ];
        $counts['missing'] = max(0, $total - $byStatus->sum());

        return view('admin.batches.submissions', [
            'work' => $work,
            'isExam' => $isExam,
            'students' => $students,
            'counts' => $counts,
            'filter' => $filter,
            'filters' => $filters,
            'closed' => $isExam ? $this->grading->examClosed($work) : !$work->acceptsSubmission(),
        ]);
    }
}
