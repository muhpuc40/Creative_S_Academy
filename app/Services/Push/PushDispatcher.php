<?php

namespace App\Services\Push;

use App\Jobs\SendWebPush;
use App\Models\PushSubscription;
use App\Notifications\StudentAlert;
use Illuminate\Notifications\Events\NotificationSent;

/**
 * After a StudentAlert is saved for the bell, queue the same message for the student's browsers -
 * only when browser notifications are set up (VAPID keys) and the student turned them on somewhere.
 * Registered in AppServiceProvider (Laravel's NotificationSent event, database channel).
 */
class PushDispatcher
{
    public function __construct(private WebPush $webPush) {}

    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || !$event->notification instanceof StudentAlert || !$this->webPush->configured()) {
            return;
        }

        $user = $event->notifiable;
        $hasBrowser = PushSubscription::where('user_type', $user->getMorphClass())->where('user_id', $user->getKey())->exists();
        if (!$hasBrowser) {
            return;
        }

        $alert = $event->notification;
        SendWebPush::dispatch($user->getMorphClass(), $user->getKey(), [
            'id' => $alert->id,          // the bell row: the browser marks it read when the message is clicked
            'kind' => $alert->kind,
            'title' => $alert->title,
            'body' => $alert->body,
            'url' => $alert->url,
        ]);
    }
}
