<?php

namespace App\Jobs;

use App\Models\PushSubscription;
use App\Services\Push\WebPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Sends one notification to every browser of one user (queued, after the database transaction
 * that made it has committed). A browser that unsubscribed (404 / 410), or whose subscription was
 * made with other keys (403: the VAPID keys were changed), is forgotten; the website registers
 * it again on the student's next visit. Push service down: tried again a little later.
 */
class SendWebPush implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(public string $userType, public int $userId, public array $payload) {}

    public function handle(WebPush $webPush): void
    {
        if (!$webPush->configured()) {
            return;
        }

        $retry = false;
        PushSubscription::where('user_type', $this->userType)->where('user_id', $this->userId)->get()
            ->each(function (PushSubscription $subscription) use ($webPush, &$retry) {
                $status = $webPush->send($subscription->endpoint, $subscription->public_key, $subscription->auth_token, $this->payload);

                if (in_array($status, [403, 404, 410], true)) {
                    $subscription->delete();
                } elseif ($status === 0 || $status === 429 || $status >= 500) {
                    $retry = true;
                } elseif ($status >= 300) {
                    Log::warning('Web push refused', ['status' => $status, 'subscription' => $subscription->id]);
                }
            });

        // only a temporary failure is tried again (browsers that already got it may get it twice;
        // the same tag makes the browser replace it instead of showing it twice)
        if ($retry && $this->attempts() < $this->tries) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 300);
        }
    }
}
