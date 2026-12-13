<?php

namespace App\Http\Controllers\Admin\Sales;

use App\Enums\OrderStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OrderRequest;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Order;
use App\Models\PaymentCombo;
use App\Models\Student;
use App\Services\Checkout\CheckoutService;
use App\Services\Notification\StudentNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Sales > Orders: every checkout, its courses, dues and the payments sent for it. An admin can
 * also order for a student (New order), priced and created by the student's own CheckoutService.
 * Money is handled under Sales > Payments, and orders expire on their own (orders:expire).
 * Opened by order number (/orders/CSA-2611-0001), never by id.
 */
class OrderController extends Controller
{
    /** GET /orders - search by order no, student name / email / phone; filter by status. */
    public function index(Request $request): View
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $request->input('status');

        $orders = Order::query()
            ->with('student:id,name,email,phone')
            ->withCount(['payments as payments_waiting' => fn ($q) => $q->where('status', 'pending')])
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.trim($request->input('q')).'%';
                $q->where(fn ($w) => $w->where('order_no', 'like', $term)
                    ->orWhereHas('student', fn ($s) => $s->where('name', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('phone', 'like', $term)));
            })
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        // how many orders are in each status (the cards above the list)
        $counts = Order::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.orders.index', [
            'orders' => $orders,
            'status' => $status,
            'counts' => $counts,
        ]);
    }

    /**
     * GET /orders/create - order for a student: the courses that can be bought now (published,
     * priced, with a batch open for enrollment and seats left) and the combos made only of them.
     * ?student={public_id} starts with that student picked.
     */
    public function create(Request $request): View
    {
        $courses = Course::published()
            ->with([
                'currentPrice.paymentRules' => fn ($q) => $q->where('is_active', true),
                'batches' => fn ($q) => $q->openForEnrollment()->orderBy('start_date'),
            ])
            ->orderBy('title')
            ->get()
            ->filter(fn (Course $course) => $course->currentPrice)
            ->map(fn (Course $course) => [
                'id' => $course->id,
                'title' => $course->title,
                'price' => $course->currentPrice->finalPrice(),
                'installments' => $course->currentPrice->paymentRules->isNotEmpty(),
                'batches' => $course->batches
                    ->map(fn (Batch $batch) => [
                        'id' => $batch->id,
                        'name' => $batch->name,
                        'starts' => $batch->start_date?->format('j M Y'),
                        'seats_left' => $batch->seatsLeft(),   // null = no limit
                    ])
                    ->filter(fn (array $batch) => $batch['seats_left'] !== 0)
                    ->values()->all(),
            ])
            ->filter(fn (array $course) => $course['batches'])
            ->values();

        $buyable = $courses->pluck('id');
        $combos = PaymentCombo::active()->with('courses:id')->orderBy('title')->get()
            ->filter(fn (PaymentCombo $combo) => $combo->courses->isNotEmpty() && $combo->courses->every(fn (Course $c) => $buyable->contains($c->id)))
            ->map(fn (PaymentCombo $combo) => ['id' => $combo->id, 'title' => $combo->title, 'course_ids' => $combo->courses->pluck('id')->values()->all()])
            ->values();

        // the student to start with: after a refused save (old input), or ?student=
        $student = $request->old('student_id')
            ? Student::find($request->old('student_id'))
            : ($request->filled('student') ? Student::where('public_id', $request->input('student'))->where('status', UserStatus::Active)->first() : null);

        return view('admin.orders.create', compact('courses', 'combos', 'student'));
    }

    /**
     * POST /orders - creates the order exactly as the student's own checkout would, with no
     * affiliate credit; its note says which admin made it. An order with something to pay sends
     * the student a message with a link to pay it; a free one opens its courses at once.
     */
    public function store(OrderRequest $request, CheckoutService $checkout, StudentNotifier $notifier): RedirectResponse
    {
        $student = Student::findOrFail($request->integer('student_id'));

        $order = $checkout->checkout(
            $student,
            $request->integer('combo_id') ?: null,
            $request->input('items'),
            $request->input('voucher_code'),
            $request->user(),
            $request->input('note'),
        );

        if ($order->status === OrderStatus::Pending) {
            $notifier->orderCreated($order);
        }

        return redirect()->route('admin.orders.show', $order)->with('success', $order->status === OrderStatus::Pending
            ? "Order {$order->order_no} created. {$student->name} got a message to pay it."
            : "Order {$order->order_no} created. Nothing to pay, so its courses are open now.");
    }

    /**
     * POST /orders/quote (JSON) - the bill for an order an admin is about to make for a student:
     * the same numbers the student's own checkout shows. Nothing is saved.
     */
    public function quote(OrderRequest $request, CheckoutService $checkout): JsonResponse
    {
        return response()->json($checkout->quote(
            Student::findOrFail($request->integer('student_id')),
            $request->integer('combo_id') ?: null,
            $request->input('items'),
            $request->input('voucher_code'),
            forAdmin: true,
        ));
    }

    /** GET /orders/{order_no} - the courses, every due, the payments, discounts and who referred the student. */
    public function show(Order $order): View
    {
        $order->load([
            'student', 'combo:id,title', 'voucher:id,code,title', 'attribution.affiliate:id,name',
            'items.course:id,title,slug', 'items.batch:id,name,start_date', 'items.installments', 'items.enrollment',
            'payments' => fn ($q) => $q->latest('id'),
            'payments.installments',
            'invoices' => fn ($q) => $q->orderBy('id'),
            'invoices.student:id,name',
        ]);

        return view('admin.orders.show', ['order' => $order]);
    }
}
