<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * One message on a notification bell (student, affiliate or instructor), saved in the notifications
 * table. Students' messages are StudentAlert (worded in StudentNotifier); affiliates' and instructors'
 * are this class (worded in PanelNotifier).
 *
 *   kind   saved as the row's `type`, e.g. welcome (the site picks the icon from it)
 *   url    a path on that user's site, e.g. /settings
 */
class BellAlert extends Notification
{
    public function __construct(
        public readonly string $kind,
        public readonly string $title,
        public readonly string $body,
        public readonly string $url,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->kind;
    }

    public function toDatabase(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url];
    }
}
