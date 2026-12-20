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
 *   GET  payouts?page=1  balance (ready, on hold, requested, paid), the rules (minimum, payout day),
 *                        whether they can ask now (and why not), where the money goes, and their requests
 *   POST payouts         ask for all their ready money (422 with the reason when they can't)
 */
class PayoutController extends Controller
{
    private const PER_PAGE = 15;

    public function __construct(private PayoutService $payouts) {}

    public function index(Request $request, string $type): JsonResponse
    {
        $user = $this->user($request);
        $summary = $this->payouts->summary($user);
        $list = $this->payouts->payouts($user)->latest('requested_at')->latest('id')->paginate(self::PER_PAGE);

        return response()->json([
            'summary' => [
                ...$summary,
                'reason_text' => $summary['reason'] ? $this->payouts->message($summary['reason'], $user) : null,
            ],
            'send_to' => $this->sendTo($user),
            'data' => collect($list->items())->map(fn ($p) => $this->row($p))->values(),
            'meta' => ['current_page' => $list->currentPage(), 'last_page' => $list->lastPage(), 'total' => $list->total()],
        ]);
    }

    public function store(Request $request, string $type): JsonResponse
    {
        $user = $this->user($request);
        $payout = $this->payouts->request($user);

        return response()->json([
            'message' => 'Payout requested. We will send ৳'.number_format((float) $payout->amount, 2).' soon.',
            'data' => $this->row($payout),
            'summary' => $this->payouts->summary($user),
        ], 201);
    }

    private function row(AffiliatePayout|InstructorPayout $payout): array
    {
        return [
            'id' => $payout->id,
            'amount' => (float) $payout->amount,
            'status' => $payout->status->value,   // requested | paid | rejected
            'requested_at' => $payout->requested_at?->toIso8601String(),
            'paid_at' => $payout->paid_at?->toIso8601String(),
            'trx_id' => $payout->trx_id,
            'note' => $payout->note,
            'rejected_at' => $payout->rejected_at?->toIso8601String(),
            'reject_reason' => $payout->reject_reason,
        ];
    }

    /** Where the money goes now (their Complete profile), or null when not filled in. */
    private function sendTo(Affiliate|Instructor $user): ?array
    {
        $profile = $user->profile;
        if (! $profile?->hasPayoutDetails()) {
            return null;
        }

        return [
            'method' => $profile->payout_method,
            'provider' => $profile->payout_provider,
            'account' => $profile->payout_account,
            'account_name' => $profile->payout_account_name,
            'branch' => $profile->payout_branch,
        ];
    }

    private function user(Request $request): Affiliate|Instructor
    {
        return $request->user();
    }
}
