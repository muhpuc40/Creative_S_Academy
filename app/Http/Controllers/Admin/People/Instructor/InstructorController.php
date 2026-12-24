<?php

namespace App\Http\Controllers\Admin\People\Instructor;

use App\Enums\ApprovalStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\People\InstructorRequest;
use App\Models\Batch;
use App\Models\Instructor;
use App\Models\InstructorEarning;
use App\Services\Notification\PanelNotifier;
use App\Services\Notification\WelcomeService;
use App\Services\Payout\PayoutService;
use App\Services\People\AccountActions;
use App\Services\People\InstructorTeachingService;
use App\Support\Media;
use App\Support\PrivateFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * People > Instructors: a sign-up waits here (pending) until an admin approves or rejects it; an approved
 * instructor can be suspended (signed out everywhere, can't log in) and reactivated. An admin can also add
 * one (approved at once). Each decision reaches the instructor: a bell message, and the welcome email once approved.
 */
class InstructorController extends Controller
{
    /** The list filter: pending | approved (and active) | rejected | suspended. */
    private const FILTERS = ['pending', 'approved', 'rejected', 'suspended'];

    public function __construct(private PanelNotifier $notifier) {}

    /** GET /people/instructors */
    public function index(Request $request): View
    {
        $filter = in_array($request->input('status'), self::FILTERS, true) ? $request->input('status') : null;

        $instructors = Instructor::query()
            ->with(['approvedBy:id,name', 'profile'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.trim((string) $request->input('q')).'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term));
            })
            ->when($filter === 'suspended', fn ($q) => $q->where('status', UserStatus::Suspended))
            ->when($filter === 'approved', fn ($q) => $q->approved()->where('status', UserStatus::Active))
            ->when(in_array($filter, ['pending', 'rejected'], true), fn ($q) => $q->where('approval_status', $filter))
            ->orderByRaw("approval_status = 'pending' desc") // sign-ups waiting for a decision first
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.people.instructors.index', [
            'instructors' => $instructors,
            'filter' => $filter,
            'pendingCount' => Instructor::where('approval_status', ApprovalStatus::Pending)->count(),
        ]);
    }

    /** GET /people/instructors/{instructor} - their page: Profile, Batches (what they teach), Earnings, Payouts (history only) and Action tabs. */
    public function show(Instructor $instructor, InstructorTeachingService $teaching, PayoutService $payouts): View
    {
        return view('admin.people.instructors.show', [
            'instructor' => $instructor->load(['profile', 'approvedBy:id,name']),
            'teaching' => $teaching->batches($instructor),
            'money' => $payouts->summary($instructor),   // the same numbers as their panel
            'earnings' => InstructorEarning::where('instructor_id', $instructor->id)
                ->with(['batch' => fn ($q) => $q->withTrashed(), 'settlement.settledBy:id,name'])
                ->latest()->latest('id')->paginate(15, ['*'], 'earnings_page')->fragment('earnings'),
            'payouts' => $instructor->payouts()->with(['paidBy:id,name', 'rejectedBy:id,name'])
                ->latest('requested_at')->latest('id')->paginate(15, ['*'], 'payouts_page')->fragment('payouts'),
            'devices' => $instructor->devices()->active()->count(),
        ]);
    }

    /**
     * GET /people/instructors/{instructor}/batches/{batch:code} - the Batches tab drawer: this instructor in one
     * batch (their classes and their money from it). Only the drawer's HTML; 404 when they
     * neither lead the batch nor taught a class in it.
     */
    public function batch(Instructor $instructor, Batch $batch, InstructorTeachingService $teaching): View
    {
        $data = $teaching->batch($instructor, $batch);
        abort_if($data === null, 404);

        return view('admin.people.instructors.partials.batch-drawer', ['instructor' => $instructor, ...$data]);
    }

    /** GET /people/instructors/{instructor}/id-document */
    public function document(Instructor $instructor): BinaryFileResponse
    {
        return PrivateFile::response($instructor->profile?->id_documents, 'id-document-'.$instructor->name);
    }

    /** GET /people/instructors/create */
    public function create(): View
    {
        return view('admin.people.instructors.create');
    }

    /** POST /people/instructors - approved, active and verified at once; gets the approved message + welcome email. */
    public function store(InstructorRequest $request, WelcomeService $welcome): RedirectResponse
    {
        $instructor = new Instructor($request->safe()->only(['name', 'email', 'phone', 'password', 'designation', 'bio']));
        $instructor->forceFill([
            'status' => UserStatus::Active,
            'approval_status' => ApprovalStatus::Approved,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'verified_at' => now(),
            'verified_channel' => 'admin',
        ]);
        if ($request->hasFile('avatar')) {
            $instructor->avatar = Media::store($request->file('avatar'), 'avatars');
        }
        $instructor->save();
        $welcome->approved($instructor, byAdmin: true);

        return redirect()->route('admin.instructors.index')->with('success', 'Instructor added. They got a welcome email.');
    }

    /** PATCH /people/instructors/{instructor}/approve - only a pending sign-up. */
    public function approve(Request $request, Instructor $instructor, WelcomeService $welcome): RedirectResponse
    {
        if ($instructor->approval_status !== ApprovalStatus::Pending) {
            return back()->with('error', 'Only a pending instructor can be approved.');
        }

        $this->decide($request, $instructor, ApprovalStatus::Approved);
        $welcome->approved($instructor);

        return back()->with('success', 'Instructor approved. They got a welcome email.');
    }

    /** PATCH /people/instructors/{instructor}/reject - only a pending sign-up. */
    public function reject(Request $request, Instructor $instructor): RedirectResponse
    {
        if ($instructor->approval_status !== ApprovalStatus::Pending) {
            return back()->with('error', 'Only a pending instructor can be rejected.');
        }

        $this->decide($request, $instructor, ApprovalStatus::Rejected);
        rescue(fn () => $this->notifier->rejected($instructor));

        return back()->with('success', 'Instructor rejected.');
    }

    /** PATCH /people/instructors/{instructor}/suspend - only an approved, active instructor; signs them out everywhere. */
    public function suspend(Instructor $instructor, AccountActions $actions): RedirectResponse
    {
        if (!$instructor->isApproved() || $instructor->status !== UserStatus::Active) {
            return back()->with('error', 'Only an approved, active instructor can be suspended.');
        }

        $actions->suspend($instructor);

        return back()->with('success', 'Instructor suspended and signed out everywhere.');
    }

    /** PATCH /people/instructors/{instructor}/reactivate */
    public function reactivate(Instructor $instructor, AccountActions $actions): RedirectResponse
    {
        if ($instructor->status !== UserStatus::Suspended) {
            return back()->with('error', 'Only a suspended instructor can be reactivated.');
        }

        $actions->reactivate($instructor);
        rescue(fn () => $this->notifier->reactivated($instructor));

        return back()->with('success', 'Instructor reactivated.');
    }

    private function decide(Request $request, Instructor $instructor, ApprovalStatus $status): void
    {
        $instructor->update([
            'approval_status' => $status,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);
    }
}
