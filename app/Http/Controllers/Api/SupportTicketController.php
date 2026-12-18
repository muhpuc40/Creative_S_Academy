<?php

namespace App\Http\Controllers\Api;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\SupportTicketMessage;
use App\Services\Support\SupportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Support tickets of the signed-in student, affiliate or instructor (/api/v1/{type}/support/...).
 * Everyone sees only their own tickets; another user's ticket number gives 404.
 */
class SupportTicketController extends Controller
{
    private const PER_PAGE = 15;

    /** New tickets one account may open in an hour (only tickets made count, not refused attempts). */
    private const NEW_PER_HOUR = 5;

    public function __construct(private SupportService $support) {}

    /** GET support/tickets?status=open|answered|closed&page=1   newest activity first */
    public function index(Request $request, string $type): JsonResponse
    {
        $user = $request->user();
        $status = TicketStatus::tryFrom((string) $request->query('status'));

        $page = SupportTicket::ownedBy($user)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest('last_reply_at')->latest('id')
            ->simplePaginate(self::PER_PAGE);

        return response()->json([
            'data' => $page->getCollection()->map(fn (SupportTicket $t) => self::summary($t))->values(),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
            // tickets with a reply the user hasn't opened yet (for a dot on the menu)
            'unread' => SupportTicket::ownedBy($user)->where('last_reply_by', 'admin')
                ->where(fn ($q) => $q->whereNull('user_read_at')->orWhereColumn('user_read_at', '<', 'last_reply_at'))
                ->count(),
        ]);
    }

    /** POST support/tickets   subject, message, attachments[] (multipart). 429 after 5 in an hour. */
    public function store(Request $request, string $type): JsonResponse
    {
        $recent = SupportTicket::ownedBy($request->user())->where('created_at', '>=', now()->subHour())->count();
        if ($recent >= self::NEW_PER_HOUR) {
            return response()->json(['message' => 'You can open up to '.self::NEW_PER_HOUR.' tickets an hour. Please try again a little later.'], 429);
        }

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:'.SupportService::MAX_MESSAGE],
        ] + SupportService::fileRules(), [], ['attachments.*' => 'file']);

        $ticket = $this->support->open($request->user(), $data['subject'], $data['message'], $request->file('attachments', []));

        return response()->json(['data' => $this->detail($ticket->fresh(), $type)], 201);
    }

    /** GET support/tickets/{ticketNo}   the ticket and its whole thread (marks it read) */
    public function show(Request $request, string $type, string $ticketNo): JsonResponse
    {
        $ticket = $this->find($request, $ticketNo);
        $this->support->markRead($ticket, byAdmin: false);

        return response()->json(['data' => $this->detail($ticket, $type)]);
    }

    /** POST support/tickets/{ticketNo}/replies   message, attachments[] (multipart). 422 once closed. */
    public function reply(Request $request, string $type, string $ticketNo): JsonResponse
    {
        $ticket = $this->find($request, $ticketNo);
        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.SupportService::MAX_MESSAGE],
        ] + SupportService::fileRules(), [], ['attachments.*' => 'file']);

        $this->support->reply($ticket, null, $data['message'], $request->file('attachments', []));

        return response()->json(['data' => $this->detail($ticket->fresh(), $type)], 201);
    }

    /** POST support/tickets/{ticketNo}/close */
    public function close(Request $request, string $type, string $ticketNo): JsonResponse
    {
        $ticket = $this->find($request, $ticketNo);
        $this->support->close($ticket);

        return response()->json(['data' => $this->detail($ticket->fresh(), $type)]);
    }

    /** GET support/attachments/{attachment}   a file from one of the user's own tickets */
    public function attachment(Request $request, string $type, SupportTicketAttachment $attachment): StreamedResponse
    {
        $ticket = $attachment->message->ticket;
        abort_unless($ticket->user_type === $request->user()->userType() && $ticket->user_id === $request->user()->getKey(), 404);

        return SupportService::disk()->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ], $attachment->isImage() ? 'inline' : 'attachment');
    }

    private function find(Request $request, string $ticketNo): SupportTicket
    {
        return SupportTicket::ownedBy($request->user())->where('ticket_no', $ticketNo)->firstOrFail();
    }

    /** One row of the list. */
    private static function summary(SupportTicket $t): array
    {
        return [
            'ticket_no' => $t->ticket_no,
            'subject' => $t->subject,
            'status' => $t->status->value,
            'status_label' => $t->status->label(),
            'last_reply_at' => $t->last_reply_at->toIso8601String(),
            'last_reply_by' => $t->last_reply_by,   // user | admin
            'unread' => $t->unreadByUser(),          // an admin replied since the user last opened it
            'created_at' => $t->created_at->toIso8601String(),
        ];
    }

    /** The ticket with its thread. An admin shows by name ("Support" if that admin was removed). */
    private function detail(SupportTicket $t, string $type): array
    {
        $t->loadMissing(['messages.admin:id,name', 'messages.attachments']);

        return self::summary($t) + [
            'closed_at' => $t->closed_at?->toIso8601String(),
            'messages' => $t->messages->map(fn (SupportTicketMessage $m) => [
                'id' => $m->id,
                'from' => $m->byAdmin() ? 'admin' : 'user',
                'author' => $m->byAdmin() ? ($m->admin?->name ?? 'Support') : 'You',
                'message' => $m->message,
                'created_at' => $m->created_at->toIso8601String(),
                'attachments' => $m->attachments->map(fn (SupportTicketAttachment $a) => [
                    'id' => $a->id,
                    'name' => $a->original_name,
                    'mime' => $a->mime,
                    'size' => $a->size,
                    'is_image' => $a->isImage(),
                    'url' => url("/api/v1/{$type}/support/attachments/{$a->id}"),   // needs the user's login
                ])->values(),
            ])->values(),
        ];
    }
}
