<?php

namespace App\Jobs;

use App\Enums\MessageChannel;
use App\Models\SupportTicket;
use App\Services\Messaging\MessageService;
use App\Services\Support\SupportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Emails a student, affiliate or instructor that an admin replied to their support ticket: the
 * newest admin message, and a button to the ticket in their own site. Goes to the account's
 * email at sending time.
 */
class SendSupportReply implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;
    public int $timeout = 120;

    public function __construct(public int $ticketId) {}

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(MessageService $messages): void
    {
        $ticket = SupportTicket::with('user')->find($this->ticketId);
        $user = $ticket?->user;
        $reply = $ticket?->messages()->whereNotNull('admin_id')->reorder()->latest('id')->first();
        if (!$user || !$reply || blank($user->email)) {
            return;
        }

        $messages->send(MessageChannel::Email, $user->email, 'support-reply', [
            'name' => $user->name,
            'ticketNo' => $ticket->ticket_no,
            'subject' => $ticket->subject,
            'reply' => $reply->message,
            'files' => $reply->attachments()->count(),
            'url' => SupportService::userUrl($ticket),
        ], "Re: {$ticket->subject} [{$ticket->ticket_no}]");
    }

    public function failed(Throwable $exception): void
    {
        Log::channel('app_file')->error('Support reply email not sent', [
            'ticket_id' => $this->ticketId,
            'error' => $exception->getMessage(),
        ]);
    }
}
