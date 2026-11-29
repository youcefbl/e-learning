<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Services\Messaging\Messaging;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Notifications\DatabaseNotification;

/**
 * In-app notifications (the same ones later sent as push notifications).
 *
 * @tags Notifications
 */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $page = $request->user()->notifications()->latest()->cursorPaginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn (DatabaseNotification $n) => [
                'id' => $n->id,
                'type' => $n->data['type'] ?? class_basename($n->type),
                'data' => $n->data,
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at->toIso8601ZuluString(),
            ]),
            'meta' => ['next_cursor' => $page->nextCursor()?->encode()],
        ]);
    }

    public function read(Request $request, string $id): Response
    {
        $request->user()->notifications()->whereKey($id)->update(['read_at' => now()]);

        return response()->noContent();
    }

    public function readAll(Request $request): Response
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }

    /** Counts for the navigation badges. */
    public function badges(Request $request, Messaging $messaging): JsonResponse
    {
        $user = $request->user();
        $ids = $messaging->listFor($user)->pluck('id');

        return response()->json([
            'notifications' => $user->unreadNotifications()->count(),
            'messages' => array_sum($messaging->unreadCounts($user, $ids)),
            'support_open' => $user->can('support.reply')
                ? Conversation::query()->where('type', 'support')->where('status', 'open')->whereNotNull('last_message_id')->count()
                : null,
        ]);
    }
}
