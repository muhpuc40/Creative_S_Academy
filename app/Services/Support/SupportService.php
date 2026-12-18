<?php

namespace App\Services\Support;

use App\Enums\TicketStatus;
use App\Jobs\SendSupportReply;
use App\Models\Admin;
use App\Models\Affiliate;
use App\Models\Instructor;
use App\Models\Student;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Services\Notification\PanelNotifier;
use App\Services\Notification\StudentNotifier;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Support tickets, used by the API (students, affiliates, instructors) and the admin panel.
 *
 *   open()   a user opens a ticket                    -> open
 *   reply()  the user writes                          -> open (waiting for an admin)
 *            an admin writes                          -> answered; the user gets a bell message + email
 *   close()  either side                              -> closed: final, nobody can write any more
 *
 * Files: up to 3 per message, JPG / PNG / WEBP / PDF, 5 MB each, on the private disk
 * (storage/app/private/support/{ticket id}/).
 */
class SupportService
{
    public const MAX_FILES = 3;
    public const MAX_FILE_KB = 5120;
    public const FILE_TYPES = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
    public const MAX_MESSAGE = 5000;

    public function __construct(private StudentNotifier $students, private PanelNotifier $panels) {}

    /** Validation rules for the files of one message (`attachments[]`). */
    public static function fileRules(): array
    {
        return [
            'attachments' => ['nullable', 'array', 'max:'.self::MAX_FILES],
            'attachments.*' => ['file', 'mimes:'.implode(',', self::FILE_TYPES), 'max:'.self::MAX_FILE_KB],
        ];
    }

    /** @param list<UploadedFile> $files */
    public function open(Student|Affiliate|Instructor $user, string $subject, string $message, array $files = []): SupportTicket
    {
        return DB::transaction(function () use ($user, $subject, $message, $files) {
            $ticket = SupportTicket::createNumbered([
                'user_type' => $user->userType(),
                'user_id' => $user->getKey(),
                'subject' => trim($subject),
                'status' => TicketStatus::Open,
                'last_reply_at' => now(),
                'last_reply_by' => 'user',
                'user_read_at' => now(),
            ]);
            $this->addMessage($ticket, null, $message, $files);

            return $ticket;
        });
    }

    /**
     * A new message on the ticket: by its owner ($admin null) or by an admin. An admin's reply
     * is sent to the user (bell + email). @param list<UploadedFile> $files
     */
    public function reply(SupportTicket $ticket, ?Admin $admin, string $message, array $files = []): SupportTicketMessage
    {
        if ($ticket->isClosed()) {
            throw ValidationException::withMessages(['message' => 'This ticket is closed. Please open a new ticket.']);
        }

        return DB::transaction(function () use ($ticket, $admin, $message, $files) {
            $reply = $this->addMessage($ticket, $admin, $message, $files);

            $ticket->update([
                'status' => $admin ? TicketStatus::Answered : TicketStatus::Open,
                'last_reply_at' => $reply->created_at,
                'last_reply_by' => $admin ? 'admin' : 'user',
                $admin ? 'admin_read_at' : 'user_read_at' => $reply->created_at,   // the writer has read it
            ]);

            if ($admin) {
                $this->tellUser($ticket);
            }

            return $reply;
        });
    }

    /** Closes the ticket for good. $admin null: the user closed it. Nothing is sent. */
    public function close(SupportTicket $ticket, ?Admin $admin = null): void
    {
        if ($ticket->isClosed()) {
            return;
        }
        $ticket->update(['status' => TicketStatus::Closed, 'closed_at' => now(), 'closed_by' => $admin?->id]);
    }

    /** The user or an admin opened the ticket: everything in it is read (for the "new reply" marks). */
    public function markRead(SupportTicket $ticket, bool $byAdmin): void
    {
        $ticket->forceFill([$byAdmin ? 'admin_read_at' : 'user_read_at' => now()])->saveQuietly();
    }

    /** @param list<UploadedFile> $files */
    private function addMessage(SupportTicket $ticket, ?Admin $admin, string $message, array $files): SupportTicketMessage
    {
        $reply = $ticket->messages()->create(['admin_id' => $admin?->id, 'message' => trim($message)]);

        foreach (array_slice($files, 0, self::MAX_FILES) as $file) {
            $ext = $file->guessExtension() ?: strtolower($file->getClientOriginalExtension());
            $path = $file->storeAs("support/{$ticket->id}", Str::random(32).'.'.$ext, 'local');

            $reply->attachments()->create([
                'path' => $path,
                'original_name' => Str::limit($file->getClientOriginalName(), 200, ''),
                'mime' => $file->getMimeType() ?: 'application/octet-stream',
                'size' => (int) $file->getSize(),
            ]);
        }

        return $reply;
    }

    /** An admin replied: a bell message now, the email once the transaction is saved. */
    private function tellUser(SupportTicket $ticket): void
    {
        $user = $ticket->user;
        if (!$user) {
            return;
        }

        $user instanceof Student
            ? $this->students->supportReplied($ticket)
            : $this->panels->supportReplied($user, $ticket);

        SendSupportReply::dispatch($ticket->id);
    }

    /** The address of the ticket in the user's own site (for emails). */
    public static function userUrl(SupportTicket $ticket): string
    {
        return match ($ticket->user_type) {
            'student' => config('sites.website').'/dashboard/support/'.$ticket->ticket_no,
            'affiliate' => config('sites.affiliate').'/support/'.$ticket->ticket_no,
            default => config('sites.instructor').'/support/'.$ticket->ticket_no,
        };
    }

    /** Stored file of an attachment (for downloads). */
    public static function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
