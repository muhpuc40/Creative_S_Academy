<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The notification bell of a student, affiliate or instructor (their own messages only). The unread
 * count also comes with GET me, so the badge needs no request of its own; the list is only loaded
 * when the bell (or the notifications page) is opened.
 */
class NotificationController extends Controller
{
    private const PER_PAGE = 15;

    /** GET notifications?page=1   newest first, 15 a page */
    public function index(Request $request, string $type): JsonResponse
    {
        $user = $request->user();
        $page = $user->notifications()->latest()->simplePaginate(self::PER_PAGE);

        return response()->json([
            'data' => $page->getCollection()->map(fn (DatabaseNotification $n) => self::present($n))->values(),
            'unread' => $user->unreadNotifications()->count(),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }

    /** POST notifications/{id}/read */
    public function read(Request $request, string $type, string $id): JsonResponse
    {
        $user = $request->user();
        $user->unreadNotifications()->whereKey($id)->update(['read_at' => now()]);

        return response()->json(['unread' => $user->unreadNotifications()->count()]);
    }

    /** POST notifications/read-all */
    public function readAll(Request $request, string $type): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['unread' => 0]);
    }

    /** @return array{id: string, kind: string, title: string, body: string, url: string, read: bool, created_at: string} */
    public static function present(DatabaseNotification $n): array
    {
        return [
            'id' => $n->id,
            'kind' => $n->type,
            'title' => (string) ($n->data['title'] ?? ''),
            'body' => (string) ($n->data['body'] ?? ''),
            'url' => (string) ($n->data['url'] ?? '/dashboard'),
            'read' => $n->read_at !== null,
            'created_at' => $n->created_at?->toIso8601String(),
        ];
    }
}
