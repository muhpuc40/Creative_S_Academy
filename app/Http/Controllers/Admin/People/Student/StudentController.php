<?php

namespace App\Http\Controllers\Admin\People\Student;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\People\StudentRequest;
use App\Models\Student;
use App\Services\Notification\WelcomeService;
use App\Support\Media;
use App\Support\StudentPicker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** People > Students: the list, adding a student, and one student's page (Profile, Enrollments, Orders, Payments, Action). */
class StudentController extends Controller
{
    /** GET /people/students */
    public function index(Request $request): View
    {
        $status = in_array($request->input('status'), ['active', 'suspended'], true) ? $request->input('status') : null;

        $students = Student::query()
            ->select(['id', 'public_id', 'name', 'email', 'phone', 'roll', 'status', 'created_at'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.trim((string) $request->input('q')).'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term)->orWhere('roll', 'like', $term));
            })
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.people.students.index', compact('students', 'status'));
    }

    /**
     * GET /people/students/search?q= (JSON) - for the admin's student search (x-admin.student-search):
     * up to 8 active students whose name, email, phone or roll contains q (2+ characters).
     */
    public function search(Request $request): JsonResponse
    {
        $term = trim((string) $request->input('q'));
        if (mb_strlen($term) < 2) {
            return response()->json(['data' => []]);
        }

        $like = '%'.$term.'%';
        $students = Student::query()
            ->where('status', UserStatus::Active)
            ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like)->orWhere('roll', 'like', $like))
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'public_id', 'name', 'email', 'phone', 'roll']);

        return response()->json(['data' => StudentPicker::rows($students)]);
    }

    /** GET /people/students/create */
    public function create(): View
    {
        return view('admin.people.students.create');
    }

    /** POST /people/students - active and verified at once; the OTP still applies on their first device. Gets the welcome message + email. */
    public function store(StudentRequest $request, WelcomeService $welcome): RedirectResponse
    {
        $student = new Student($request->safe()->only(['name', 'email', 'phone', 'password', 'roll', 'date_of_birth', 'gender', 'address']));
        $student->status = UserStatus::Active;
        $student->forceFill(['verified_at' => now(), 'verified_channel' => 'admin']);
        if ($request->hasFile('avatar')) {
            $student->avatar = Media::store($request->file('avatar'), 'avatars');
        }
        $student->save();
        $welcome->welcome($student, byAdmin: true);

        return redirect()->route('admin.students.show', $student)->with('success', 'Student added.');
    }

    /** GET /people/students/{student} */
    public function show(Student $student): View
    {
        $student->load([
            'enrollments' => fn ($q) => $q->with(['course:id,title', 'batch:id,name', 'certificate:id,enrollment_id,certificate_no,rejected_at'])->latest('enrolled_at'),
            'orders' => fn ($q) => $q->with('voucher:id,code')->latest('id'),
            'payments' => fn ($q) => $q->with(['order:id,order_no', 'verifier:id,name'])->latest('id'),
        ]);

        return view('admin.people.students.show', [
            'student' => $student,
            'devices' => $student->devices()->active()->count(),
        ]);
    }

    /** PUT /people/students/{student} - the Profile tab. */
    public function update(StudentRequest $request, Student $student): RedirectResponse
    {
        $student->fill($request->safe()->only(['name', 'email', 'phone', 'roll', 'date_of_birth', 'gender', 'address']));

        if ($request->boolean('verified') !== ($student->verified_at !== null)) {
            $student->forceFill($request->boolean('verified')
                ? ['verified_at' => now(), 'verified_channel' => 'admin']
                : ['verified_at' => null, 'verified_channel' => null]);
        }

        $oldAvatar = $student->avatar;
        if ($request->hasFile('avatar')) {
            $student->avatar = Media::store($request->file('avatar'), 'avatars');
        } elseif ($request->boolean('remove_avatar')) {
            $student->avatar = null;
        }

        $student->save();
        if ($student->avatar !== $oldAvatar) {
            Media::delete($oldAvatar); // only after the new one is saved
        }

        return back()->with('success', 'Profile saved.');
    }
}
