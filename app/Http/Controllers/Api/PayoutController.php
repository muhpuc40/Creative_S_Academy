<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Models\AffiliatePayout;
use App\Models\Instructor;
use App\Models\InstructorPayout;
use App\Services\Payout\PayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Affiliate / instructor panel: Payouts. Their own only.
 *   GET  payouts?page=1          balance (earned, on hold, available, requested, paid), the rules (minimum,
 *                                multiple of 100, payout day), whether they can ask now (and why not), their
 *                                payment details and their requests
 *   POST payouts                 amount: ask for that much of the balance (422 with the reason when they can't)
 *   POST payouts/{payout}/cancel take back the open request
 * Payment details are filled in on the Complete profile page (ProfileDetailsController); here they are only shown.
 */
class PayoutController extends Controller
{
    private const PER_PAGE = 15;

    public function __construct(private PayoutService $payouts) {}

    public function index(Request $request, string $type): JsonResponse
    {
        $user = $this->user($request);
        $list = $this->payouts->payouts($user)->latest('requested_at')->latest('id')->paginate(self::PER_PAGE);

        return response()->json([
            'summary' => $this->summary($user),
            ...$this->paymentDetails($user),
            'data' => collect($list->items())->map(fn ($p) => $this->row($p))->values(),
            'meta' => ['current_page' => $list->currentPage(), 'last_page' => $list->lastPage(), 'total' => $list->total()],
        ]);
    }

    public function store(Request $request, string $type): JsonResponse
    {
        $user = $this->user($request);
        $payout = $this->payouts->request($user, $request->input('amount'));

        return response()->json([
            'message' => 'Payout requested. We will send ৳'.number_format((float) $payout->amount, 2).' soon.',
            'data' => $this->row($payout),
            'summary' => $this->summary($user),
        ], 201);
    }

    public function cancel(Request $request, string $type, int $payout): JsonResponse
    {
        $user = $this->user($request);
        $cancelled = $this->payouts->cancel($user, $payout);

        return response()->json([
            'message' => 'Payout request cancelled. The money is back in your balance.',
            'data' => $this->row($cancelled),
            'summary' => $this->summary($user),
        ]);
    }

    private function summary(Affiliate|Instructor $user): array
    {
        $summary = $this->payouts->summary($user);

        return [...$summary, 'reason_text' => $summary['reason'] ? $this->payouts->message($summary['reason'], $user) : null];
    }

    private function row(AffiliatePayout|InstructorPayout $payout): array
    {
        return [
            'id' => $payout->id,
            'amount' => (float) $payout->amount,
            'status' => $payout->status->value,   // requested | paid | rejected | cancelled
            'requested_at' => $payout->requested_at?->toIso8601String(),
            'paid_at' => $payout->paid_at?->toIso8601String(),
            'trx_id' => $payout->trx_id,
            'note' => $payout->note,
            'rejected_at' => $payout->rejected_at?->toIso8601String(),
            'reject_reason' => $payout->reject_reason,
            'cancelled_at' => $payout->cancelled_at?->toIso8601String(),
            // the account a paid one went to, saved that day (their profile may have changed since)
            'sent_to' => $payout->payout_account ? ['provider' => $payout->payout_provider, 'account' => $payout->payout_account] : null,
        ];
    }

    /** Where the money goes (from their Complete profile), filled in or not. */
    private function paymentDetails(Affiliate|Instructor $user): array
    {
        $profile = $user->profile;

        return [
            'payment_details' => [
                'complete' => (bool) $profile?->hasPayoutDetails(),
                'payout_method' => $profile?->payout_method,
                'payout_provider' => $profile?->payout_provider,
                'payout_account' => $profile?->payout_account,
                'payout_account_name' => $profile?->payout_account_name,
                'payout_branch' => $profile?->payout_branch,
            ],
        ];
    }

    private function user(Request $request): Affiliate|Instructor
    {
        return $request->user();
    }
}
