<?php

namespace App\Jobs;

use App\Enums\MessageChannel;
use App\Enums\PayoutStatus;
use App\Models\AffiliatePayout;
use App\Models\InstructorPayout;
use App\Services\Messaging\MessageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Emails an affiliate / instructor that their payout request was paid or rejected (after the commit). */
class SendPayoutUpdate implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;
    public int $timeout = 120;

    /** @param string $type affiliate | instructor */
    public function __construct(public string $type, public int $payoutId) {}

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(MessageService $messages): void
    {
        $payout = $this->type === 'affiliate' ? AffiliatePayout::find($this->payoutId) : InstructorPayout::find($this->payoutId);
        $user = $payout?->owner();
        if (!$payout || !$user || $user->trashed() || blank($user->email) || $payout->status === PayoutStatus::Requested) {   // no email to a deleted account
            return;
        }

        $paid = $payout->status === PayoutStatus::Paid;
        $profile = $user->profile;
        $sentTo = $profile?->hasPayoutDetails()
            ? trim("{$profile->payout_provider} {$profile->payout_account}")
            : null;

        $messages->send(MessageChannel::Email, $user->email, 'payout-update', [
            'name' => $user->name,
            'paid' => $paid,
            'amount' => number_format((float) $payout->amount, 2),
            'trxId' => $payout->trx_id,
            'sentTo' => $sentTo,
            'note' => $payout->note,
            'reason' => $payout->reject_reason,
            'url' => config('sites.'.$this->type).'/payouts',
        ], $paid ? 'Your payout was sent' : 'Your payout request was not approved');
    }

    public function failed(Throwable $exception): void
    {
        Log::channel('app_file')->error('Payout email not sent', [
            'type' => $this->type,
            'payout_id' => $this->payoutId,
            'error' => $exception->getMessage(),
        ]);
    }
}
