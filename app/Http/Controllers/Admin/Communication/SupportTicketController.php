<?php

namespace App\Http\Controllers\Admin\Communication;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Models\Instructor;
use App\Models\Student;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Services\Support\SupportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Support tickets of students, affiliates and instructors: list, one ticket (the conversation),
 * reply (with files), close. The rules are in SupportService; the user gets a bell message and
 * an email when an admin replies.
 */
class SupportTicketController extends Controller
{
    public const WHO = ['student' => 'Student', 'affiliate' => 'Affiliate', 'instructor' => 'Instructor'];

    public function __construct(private SupportService $support) {}

    /** GET support   ?status=open|answered|closed  &who=student|affiliate|instructor  &q= */
    public function index(Request $request): View
    {
        $status = TicketStatus::tryFrom((string) $request->input('status'));
        $who = array_key_exists((string) $request->input('who'), self::WHO) ? $request->input('who') : null;
        $term = trim((string) $request->input('q'));

        $tickets = SupportTicket::query()
            ->with('user')
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($who, fn ($q) => $q->where('user_type', $who))
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.$term.'%';
                $q->where(fn ($w) => $w->where('ticket_no', 'like', $like)
                    ->orWhere('subject', 'like', $like)
                    ->orWhereHasMorph('user', [Student::class, Affiliate::class, Instructor::class], fn (Builder $u) => $u
                        ->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)));
            })
            ->latest('last_reply_at')->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.support.index', [
            'tickets' => $tickets,
            'status' => $status,
            'who' => $who,
            'filtered' => $status || $who || $term !== '',
        ]);
    }

    /** GET support/{ticket_no}   (marks it read for admins) */
    public function show(SupportTicket $ticket): View
    {
        $ticket->load(['user', 'closedBy:id,name', 'messages.admin:id,name', 'messages.attachments']);
        $this->support->markRead($ticket, byAdmin: true);

        return view('admin.support.show', ['ticket' => $ticket]);
    }

    /** POST support/{ticket_no}/replies   message, attachments[] */
    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.SupportService::MAX_MESSAGE],
        ] + SupportService::fileRules(), [], ['attachments.*' => 'file']);

        $this->support->reply($ticket, $request->user(), $data['message'], $request->file('attachments', []));

        return redirect()->route('admin.support.show', $ticket)
            ->with('success', 'Reply sent. '.($ticket->user?->name ?? 'The user').' gets a notification and an email.');
    }

    /** POST support/{ticket_no}/close */
    public function close(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->support->close($ticket, $request->user());

        return back()->with('success', "Ticket {$ticket->ticket_no} is closed.");
    }

    /** GET support/attachments/{attachment}   images open in the browser, PDFs download */
    public function attachment(SupportTicketAttachment $attachment): StreamedResponse
    {
        return SupportService::disk()->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime,
            'X-Content-Type-Options' => 'nosniff',
        ], $attachment->isImage() ? 'inline' : 'attachment');
    }
}
