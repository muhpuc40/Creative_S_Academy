<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * One message on the student's notification bell (and in their browser, when they turned browser
 * notifications on - see App\Services\Push\PushDispatcher). The wording is written in
 * App\Services\Notification\StudentNotifier; this class only carries it.
 *
 *   kind   saved as the row's `type`: payment_verified, payment_rejected, courses_opened,
 *          access_extended, access_ending, exam_result, assignment_graded, class_added,
 *          class_changed, class_cancelled, voucher_given (the website picks the icon from it)
 *   url    a website path the message opens, e.g. /dashboard/payments/CSA-2611-0001
 */
class StudentAlert extends Notification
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
