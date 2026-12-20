<?php

namespace App\Http\Controllers\Admin\Batch;

use App\Enums\AssignmentStatus;
use App\Enums\BatchStatus;
use App\Enums\ClassStatus;
use App\Enums\ExamStatus;
use App\Enums\ItemType;
use App\Http\Controllers\Admin\Batch\Concerns\ManagesBatch;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BatchRequest;
use App\Models\Batch;
use App\Models\ClassAttendance;
use App\Models\Course;
use App\Models\CourseContent;
use App\Models\EnrollmentResult;
use App\Models\Instructor;
use App\Models\InstructorFundEntry;
use App\Models\InstructorSettlement;
use App\Models\Student;
use App\Services\Google\GoogleMeet;
use App\Services\Payout\SettlementService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * GET /batches            cards (3 per row)
 * GET /batches/create     new batch
 * GET /batches/{id}       details: overview, classes, exams, assignments, students
 */
class BatchController extends Controller
{
    use ManagesBatch;

    public function index(Request $request): View
    {
        $batches = Batch::query()
            ->with(['course:id,title,thumbnail', 'instructor:id,name'])
            ->withCount(['classes', 'exams', 'assignments'])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%'.$request->input('q').'%')
                ->orWhere('code', 'like', '%'.$request->input('q').'%')))
            ->when($request->filled('course'), fn ($q) => $q->where('course_list_id', $request->input('course')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate(9)
            ->withQueryString();

        return view('admin.batches.index', [
            'batches' => $batches,
            'courses' => Course::orderBy('title')->get(['id', 'title']),
            'statuses' => BatchStatus::cases(),
        ]);
    }

    public function create(): View
    {
        return view('admin.batches.create', $this->formData(new Batch(['start_date' => now()])));
    }

    public function store(BatchRequest $request): RedirectResponse
    {
        $data = $this->prepare($request->validated());
        $data['code'] = $data['code'] ?: $this->makeCode(Course::findOrFail($data['course_list_id']));

        $batch = Batch::create($data);

        return redirect()->route('admin.batches.show', $batch)->with('success', 'Batch created. Now add its class schedule.');
    }

    public function show(Request $request, Batch $batch, GoogleMeet $meet, SettlementService $settlements): View
    {
        $request->validate(['student' => ['nullable', 'string', 'max:100']]);

        $batch->load([
            'course:id,title,slug,thumbnail',
            'instructor:id,name',
            'classes' => fn ($q) => $q->withCount(['attendance as attended_count' => fn ($a) => $a->whereIn('status', [ClassAttendance::STATUS_PRESENT, ClassAttendance::STATUS_LATE])]),
            'classes.item.module', 'classes.item.content:id,name,url,file_path,file_disk',
            'classes.instructor:id,name', 'classes.liveInfo.recording:id,name',
            'exams' => fn ($q) => $q->withCount([
                'results as answers_count' => fn ($r) => $r->whereNotNull('submitted_at'),
                'results as unmarked_count' => fn ($r) => $r->where('status', EnrollmentResult::STATUS_SUBMITTED),
            ]),
            'exams.item.module', 'exams.item.content:id,name',
            'assignments' => fn ($q) => $q->withCount([
                'results as submissions_count' => fn ($r) => $r->whereNotNull('submitted_at'),
                'results as unmarked_count' => fn ($r) => $r->where('status', EnrollmentResult::STATUS_SUBMITTED),
            ]),
            'assignments.item.module', 'assignments.item.content:id,name',
        ]);

        $options = $this->itemOptions($batch);

        // item id => type, so the class form can show the live link fields only for live items
        $itemTypes = [];
        foreach ($options as $type => $list) {
            foreach ($list as $item) {
                $itemTypes[(string) $item['id']] = $type;
            }
        }

        return view('admin.batches.show', [
            'batch' => $batch,
            'itemOptions' => $options,
            'itemTypes' => $itemTypes,
            'instructors' => Instructor::approved()->orderBy('name')->get(['id', 'name']),
            'contents' => CourseContent::orderBy('name')->get(['id', 'name']),
            'meetReady' => $meet->ready(), // "Generate" Google Meet link in the class form
            'enrolledCount' => $batch->enrollments()->count(),
            'students' => $this->students($request, $batch),
            'studentTotals' => [
                'liveClasses' => $this->endedLiveClassIds($batch)->count(),
                'assignments' => $batch->assignments->where('status', '!=', AssignmentStatus::Draft)->count(),
                'exams' => $batch->exams->where('status', '!=', ExamStatus::Cancelled)->count(),
            ],
            // Instructor fund tab
            'fund' => $fund = $settlements->fund($batch),
            'fundTeachers' => $teachers = $settlements->classCounts($batch),
            'fundSuggestion' => $settlements->suggest($fund['ready'], $teachers),
            'settlements' => InstructorSettlement::where('batch_list_id', $batch->id)
                ->with(['earnings.instructor:id,name', 'settledBy:id,name'])->latest()->latest('id')->get(),
            'fundEntries' => InstructorFundEntry::where('batch_list_id', $batch->id)
                ->with(['installment:id,title', 'orderItem:id,order_list_id', 'orderItem.order:id,order_no,student_id', 'orderItem.order.student:id,public_id,name'])
                ->latest()->latest('id')->paginate(15, ['*'], 'fund_page')->fragment('fund'),
        ]);
    }

    /**
     * Students tab: enrolled students with their progress, attendance (of the live classes that
     * are over), submissions and access end. All counts come with the page query, none per row.
     */
    private function students(Request $request, Batch $batch): LengthAwarePaginator
    {
        $ended = $this->endedLiveClassIds($batch)->all();

        return $batch->enrollments()
            ->with('student:id,name,email,phone,avatar')
            ->withCount([
                'attendance as attended_count' => fn ($q) => $q->whereIn('class_schedule_id', $ended)->whereIn('status', [ClassAttendance::STATUS_PRESENT, ClassAttendance::STATUS_LATE]),
                'attendance as excused_count' => fn ($q) => $q->whereIn('class_schedule_id', $ended)->where('status', ClassAttendance::STATUS_EXCUSED),
                'results as assignments_count' => fn ($q) => $q->where('type', EnrollmentResult::TYPE_ASSIGNMENT)->whereNotNull('submitted_at'),
                'results as exams_count' => fn ($q) => $q->where('type', EnrollmentResult::TYPE_EXAM)->whereNotNull('submitted_at'),
            ])
            ->when($request->filled('student'), function ($q) use ($request) {
                $term = '%'.trim($request->input('student')).'%';
                $q->whereHas('student', fn ($s) => $s->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term));
            })
            ->orderBy(Student::select('name')->whereColumn('students.id', 'enrolled_user_list.student_id'))
            ->paginate(25, ['*'], 'students_page')
            ->withQueryString()
            ->fragment('students');
    }

    /** Live classes of the batch that are over and weren't cancelled (what attendance % counts). */
    private function endedLiveClassIds(Batch $batch)
    {
        return $batch->classes
            ->filter(fn ($c) => $c->status !== ClassStatus::Cancelled && $c->item?->item_type === ItemType::Live && now()->gt($c->endsAt()))
            ->pluck('id');
    }

    public function edit(Batch $batch): View
    {
        return view('admin.batches.edit', $this->formData($batch));
    }

    public function update(BatchRequest $request, Batch $batch): RedirectResponse
    {
        $data = $this->prepare($request->validated());
        $data['code'] = $data['code'] ?: $batch->code;

        // A batch that already has classes / exams / assignments keeps its course (they belong to its items).
        if ($this->hasSchedule($batch)) {
            $data['course_list_id'] = $batch->course_list_id;
        }

        $batch->update($data);

        return redirect()->route('admin.batches.show', $batch)->with('success', 'Batch updated.');
    }

    public function destroy(Batch $batch): RedirectResponse
    {
        if ($this->hasSchedule($batch)) {
            return back()->with('error', 'This batch has classes, exams or assignments. Delete them first, or set the batch status to Cancelled.');
        }

        $batch->delete();

        return redirect()->route('admin.batches.index')->with('success', 'Batch deleted.');
    }

    private function hasSchedule(Batch $batch): bool
    {
        return $batch->classes()->exists() || $batch->exams()->exists() || $batch->assignments()->exists();
    }

    private function formData(Batch $batch): array
    {
        return [
            'batch' => $batch,
            'courses' => Course::orderBy('title')->get(['id', 'title']),
            'instructors' => Instructor::approved()->orderBy('name')->get(['id', 'name']),
            'statuses' => BatchStatus::cases(),
            'courseLocked' => $batch->exists && $this->hasSchedule($batch),
        ];
    }

    private function prepare(array $data): array
    {
        $data['is_active'] = (bool) ($data['is_active'] ?? false);
        $data['code'] = isset($data['code']) ? Str::upper($data['code']) : null;

        return $data;
    }

    /** FSW-1, FSW-2 ... made from the first letters of the course title. */
    private function makeCode(Course $course): string
    {
        $letters = collect(preg_split('/\s+/', trim($course->title)))
            ->filter()
            ->map(fn ($word) => Str::upper(Str::substr($word, 0, 1)))
            ->take(4)
            ->implode('');

        $prefix = preg_match('/^[A-Z0-9]+$/', $letters) ? $letters : 'B';
        $number = Batch::withTrashed()->where('course_list_id', $course->id)->count() + 1;

        do {
            $code = $prefix.'-'.$number++;
        } while (Batch::withTrashed()->where('code', $code)->exists());

        return $code;
    }
}
