<?php

namespace App\Http\Controllers\Api\Affiliate;

use App\Enums\AmountType;
use App\Enums\CommissionStatus;
use App\Enums\InstallmentStatus;
use App\Http\Controllers\Api\Affiliate\Concerns\ListsOwnData;
use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Models\OrderItemInstallment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The affiliate's commissions: one per verified payment of a course a referred student bought (a full
 * payment, or each installment), made by PaymentShareService when the payment is verified.
 *
 * GET /api/v1/affiliate/earnings?period=today|7d|30d|all&status=...&page=1
 *   status: on_hold | ready | requested | paid (empty = all). "waiting" and "reversed" no longer
 *   happen; they are still accepted (and match nothing) until the panel stops offering them.
 *   Cards follow the period only; the status filter narrows the table.
 * GET /api/v1/affiliate/earnings/{id}: one commission with the course's installments, calculation and timeline.
 */
class EarningController extends Controller
{
    use ListsOwnData;

    private const STATUSES = ['on_hold', 'ready', 'requested', 'paid', 'waiting', 'reversed'];

    public function index(Request $request, string $type): JsonResponse
    {
        $data = $request->validate([
            'period' => ['nullable', 'in:' . implode(',', self::PERIODS)],
            'status' => ['nullable', 'in:' . implode(',', self::STATUSES)],
        ]);

        /** @var Affiliate $affiliate */
        $affiliate = $request->user();
        $since = $this->since($data['period'] ?? '30d');

        $inPeriod = fn () => AffiliateCommission::query()
            ->where('affiliate_id', $affiliate->id)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since));

        $onHold = $this->sum($this->withStatus($inPeriod(), 'on_hold'));
        $summary = [
            'sales' => $inPeriod()->distinct()->count('affiliate_conversion_id'),   // courses sold
            'payments' => $inPeriod()->count(),
            'total' => $this->sum($inPeriod()),
            'on_hold' => $onHold,
            'waiting' => $onHold,   // the panel's "Waiting" card (= on hold now)
            'ready' => $this->sum($this->withStatus($inPeriod(), 'ready')),
            'requested' => $this->sum($this->withStatus($inPeriod(), 'requested')),
            'paid' => $this->sum($this->withStatus($inPeriod(), 'paid')),
        ];

        $rows = $this->withStatus($inPeriod(), $data['status'] ?? null)
            ->with(['installment:id,title,sequence,amount', 'conversion.student:id,name,email', 'conversion.order:id,order_no', 'conversion.orderItem.course:id,title', 'conversion.orderItem.installments:id,order_item_id,status'])
            ->latest()->latest('id')
            ->paginate(self::PER_PAGE)
            ->through(fn (AffiliateCommission $c) => $this->row($c));

        return response()->json([
            'summary' => $summary,
            'data' => $rows->items(),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()],
        ]);
    }

    public function show(Request $request, string $type, int $commission): JsonResponse
    {
        /** @var Affiliate $affiliate */
        $affiliate = $request->user();

        $item = AffiliateCommission::where('affiliate_id', $affiliate->id)
            ->with([
                'installment:id,title,sequence,amount',
                'payout:id,status,requested_at,paid_at,trx_id',
                'conversion.student:id,name,email',
                'conversion.order:id,order_no',
                'conversion.orderItem.course:id,title',
                'conversion.orderItem.batch:id,name',
                'conversion.orderItem.installments' => fn ($q) => $q->orderBy('sequence')->with('dueBeforeModule:id,title'),
            ])
            ->findOrFail($commission);

        $orderItem = $item->conversion?->orderItem;
        $installments = $orderItem?->installments ?? collect();

        return response()->json(['data' => [
            ...$this->row($item),
            'batch' => $orderItem?->batch?->name,
            'calculation' => $this->calculation($item),
            'installments' => $installments->map(fn (OrderItemInstallment $i) => [
                'title' => $i->title,
                'amount' => (float) $i->amount,
                'due' => $i->dueBeforeModule ? "Before \u{201C}{$i->dueBeforeModule->title}\u{201D}" : ($i->sequence <= 1 ? 'At enrollment' : 'Any time'),
                'status' => $i->status->value, // unpaid | pending (being checked) | paid | cancelled
                'paid_at' => $i->paid_at?->toIso8601String(),
                'is_this' => $i->id === $item->order_item_installment_id,   // the payment this commission is from
            ])->values(),
            'timeline' => $this->timeline($item),
        ]]);
    }

    /** One row of the table (also the top of the detail view). */
    private function row(AffiliateCommission $commission): array
    {
        $conversion = $commission->conversion;
        $installments = $conversion?->orderItem?->installments ?? collect();
        $counted = $installments->where('status', '!=', InstallmentStatus::Cancelled);

        return [
            'id' => $commission->id,
            'sold_at' => $commission->created_at?->toIso8601String(),   // when this payment was verified
            'order_no' => $conversion?->order?->order_no,
            'student' => $this->shortName($conversion?->student?->name),
            'email' => $conversion?->student?->email,
            'course' => $conversion?->orderItem?->course?->title,
            'payment' => $commission->installment?->title,               // Full payment / Admission / 2nd installment
            'sale_amount' => (float) $commission->base_amount,           // what the student paid in this payment
            'course_price' => (float) ($conversion?->sale_amount ?? 0),
            'amount' => (float) $commission->amount,
            'rate_type' => $commission->rate_type->value,
            'rate_value' => (float) $commission->rate_value,
            'status' => $this->status($commission),
            'ready_at' => $commission->available_at?->toIso8601String(),
            'paid_at' => $commission->paid_at?->toIso8601String(),
            'installments_paid' => $counted->where('status', InstallmentStatus::Paid)->count(),
            'installments_total' => $counted->count(),
        ];
    }

    /** What the affiliate sees (AffiliateCommission::displayStatus, shared with the admin's Earnings tab). */
    private function status(AffiliateCommission $commission): string
    {
        return $commission->displayStatus();
    }

    /** The same rule as status(), as a query. */
    private function withStatus(Builder $query, ?string $status): Builder
    {
        return match ($status) {
            'waiting', 'reversed' => $query->whereRaw('1 = 0'),   // no longer happen (see the class comment)
            'on_hold' => $query->where('status', CommissionStatus::Available)->where('available_at', '>', now()),
            'ready' => $query->where('status', CommissionStatus::Available)
                ->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '<=', now())),
            'requested' => $query->where('status', CommissionStatus::Requested),
            'paid' => $query->where('status', CommissionStatus::Paid),
            default => $query,
        };
    }

    private function sum(Builder $query): float
    {
        return round((float) $query->sum('amount'), 2);
    }

    /** "10% of ৳5,000 = ৳500": the rate applied to this payment. */
    private function calculation(AffiliateCommission $commission): string
    {
        $base = $this->taka((float) $commission->base_amount);
        $amount = $this->taka((float) $commission->amount);

        if ($commission->rate_type === AmountType::Percent) {
            $rate = rtrim(rtrim(number_format((float) $commission->rate_value, 2), '0'), '.');

            return "{$rate}% of {$base} = {$amount}";
        }

        return "Flat {$amount}";
    }

    /**
     * payment verified -> ready -> (requested) -> paid, each with its date or null when still to come.
     * "ready" has its expected date (verified + hold days).
     */
    private function timeline(AffiliateCommission $commission): array
    {
        $status = $this->status($commission);
        $payout = $commission->payout;

        $steps = [
            ['step' => 'sold', 'at' => $commission->created_at?->toIso8601String(), 'done' => true],
            ['step' => 'ready', 'at' => $commission->available_at?->toIso8601String(), 'done' => in_array($status, ['ready', 'requested', 'paid'], true)],
        ];
        if ($payout?->requested_at) {
            $steps[] = ['step' => 'requested', 'at' => $payout->requested_at->toIso8601String(), 'done' => true];
        }
        $steps[] = ['step' => 'paid', 'at' => ($commission->paid_at ?? $payout?->paid_at)?->toIso8601String(), 'done' => $status === 'paid', 'trx_id' => $status === 'paid' ? $payout?->trx_id : null];

        return $steps;
    }

    private function taka(float $amount): string
    {
        return '৳' . number_format($amount, fmod($amount, 1.0) == 0.0 ? 0 : 2);
    }
}
