<?php

namespace App\Http\Controllers\Admin\Sales;

use App\Enums\InstallmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RecordPaymentRequest;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemInstallment;
use App\Models\PaymentAccount;
use App\Models\Student;
use App\Services\Payment\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Sales > Payments > Record payment: money an admin received for a student's order (cash at the
 * office, or a transfer the student couldn't send in). Saved through the student's own
 * PaymentService::submit() and approved at once (record()), so it enrolls, unlocks and sends the
 * invoice exactly like a verified payment.
 */
class RecordPaymentController extends Controller
{
    /**
     * GET /payments/create - pick the student, then one of their unpaid orders (?student=), then
     * the dues it pays and how (?order=).
     */
    public function create(Request $request): View
    {
        if ($request->filled('order')) {
            $order = Order::where('order_no', $request->input('order'))
                ->with(['student', 'items.course:id,title', 'items.batch:id,name', 'items.installments'])
                ->firstOrFail();

            return view('admin.payments.create', [
                'order' => $order,
                // per course, its dues still open, in order (what the student's own payment form offers)
                'courses' => $order->items
                    ->map(fn (OrderItem $item) => [
                        'title' => $item->course?->title ?? 'Course removed',
                        'batch' => $item->batch?->name,
                        'dues' => $item->installments->sortBy('sequence')
                            ->filter(fn (OrderItemInstallment $due) => in_array($due->status, [InstallmentStatus::Unpaid, InstallmentStatus::Pending], true))
                            ->map(fn (OrderItemInstallment $due) => [
                                'id' => $due->id,
                                'title' => $due->title,
                                'amount' => (float) $due->amount,
                                'status' => $due->status->value,
                                // being verified: the student's payment to review first
                                'review_url' => $due->payment_id ? route('admin.payments.show', $due->payment_id) : null,
                            ])->values()->all(),
                    ])
                    ->filter(fn (array $course) => $course['dues'])
                    ->values(),
                'accounts' => PaymentAccount::query()->orderByDesc('is_active')->orderBy('sort_order')->get(),
            ]);
        }

        $student = $request->filled('student') ? Student::where('public_id', $request->input('student'))->firstOrFail() : null;

        return view('admin.payments.pick-order', [
            'student' => $student,
            'orders' => $student ? $student->orders()->payable()->with('items.course:id,title')->latest('id')->get() : collect(),
        ]);
    }

    /**
     * POST /payments - saved as the student's own payment and approved at once: the dues are paid,
     * the course opens (or unlocks) and the student gets the invoice. As on the student's own
     * payment form, the method and provider are the account's.
     */
    public function store(RecordPaymentRequest $request, PaymentService $payments): RedirectResponse
    {
        $account = PaymentAccount::findOrFail($request->integer('payment_account_id'));

        $payment = $payments->record($request->user(), Order::findOrFail($request->integer('order_id')), $request->input('installment_ids'), [
            'amount' => $request->input('amount'),
            'method' => $account->method->value,
            'payment_account_id' => $account->id,
            'provider' => $account->provider,
            'sender_account' => $request->input('sender_account'),
            'trx_id' => $request->input('trx_id'),
            'paid_at' => $request->input('paid_at'),
            'note' => $request->input('note'),
        ]);

        return redirect()->route('admin.payments.show', $payment)
            ->with('success', "Payment recorded and approved. {$payment->student->name} gets the invoice by email and SMS.");
    }
}
