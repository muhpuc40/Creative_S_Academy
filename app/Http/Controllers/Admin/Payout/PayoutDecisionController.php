<?php

namespace App\Http\Controllers\Admin\Payout;

use App\Http\Controllers\Controller;
use App\Models\AffiliatePayout;
use App\Models\InstructorPayout;
use App\Services\Payout\PayoutService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The admin's decision on a payout request, made on its page (Sales > Payouts > View).
 * The affiliate / instructor gets a bell message and an email (PayoutService).
 */
class PayoutDecisionController extends Controller
{
    public function __construct(private PayoutService $payouts) {}

    /** PATCH /payout/requests/{type}/{payout}/pay - the money was sent (by hand); trx_id = its reference. */
    public function pay(Request $request, string $type, int $payout): RedirectResponse
    {
        $data = $request->validate([
            'trx_id' => ['required', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:1000'],
            'account' => ['nullable', 'string', 'max:60'],   // the account the page showed
        ], attributes: ['trx_id' => 'transaction ID']);
        $payout = $this->find($type, $payout);

        // They changed their account while this page was open: the admin may have sent it to the old one.
        if (($data['account'] ?? null) !== $payout->owner()?->profile?->payout_account) {
            return back()->withInput()->withErrors(['trx_id' => 'Their payment account changed after you opened this page. Check the new account, then submit again.']);
        }

        return $this->decide(
            fn () => $this->payouts->pay($request->user(), $payout, $data['trx_id'], $data['note'] ?? null),
            'Payout marked as paid. They got a notification and an email.',
        );
    }

    /** PATCH /payout/requests/{type}/{payout}/reject - the money goes back to their balance. */
    public function reject(Request $request, string $type, int $payout): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $payout = $this->find($type, $payout);

        return $this->decide(
            fn () => $this->payouts->reject($request->user(), $payout, $data['reason']),
            'Payout request rejected. The money is back in their balance.',
        );
    }

    private function find(string $type, int $id): AffiliatePayout|InstructorPayout
    {
        return $type === 'affiliate' ? AffiliatePayout::findOrFail($id) : InstructorPayout::findOrFail($id);
    }

    /** Already paid, rejected or cancelled meanwhile: say so, nothing changes. */
    private function decide(Closure $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (ValidationException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $success);
    }
}
