<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiError;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MessageResource;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Messaging\Messaging;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Class chats and support threads. Real-time updates arrive on the private
 * channel `conversation.{id}` (events `message.sent`, `message.changed`).
 *
 * @tags Messages
 */
class ConversationController extends Controller
{
    public function __construct(protected Messaging $messaging) {}

    /** The user's conversations with unread counts. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $list = $this->messaging->listFor($user);
        $unread = $this->messaging->unreadCounts($user, $list->pluck('id'));

        return response()->json(['data' => $list->map(fn (Conversation $c) => $this->json($c, $unread[$c->id] ?? 0, $user))->values()]);
    }

    /** The student's own support thread (created on first use). */
    public function support(Request $request): JsonResponse
    {
        $c = $this->messaging->supportFor($request->user())->load(['lastMessage.user', 'student']);

        return response()->json($this->json($c, $this->messaging->unreadCounts($request->user(), collect([$c->id]))[$c->id] ?? 0, $request->user()));
    }

    /**
     * Support inbox for staff. `status=open` (default) or `resolved`.
     */
    public function inbox(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('support.reply'), 403);
        $list = Conversation::query()->where('type', Conversation::SUPPORT)
            ->where('status', $request->query('status') === 'resolved' ? 'resolved' : 'open')
            ->whereNotNull('last_message_id')
            ->with(['lastMessage.user', 'student'])
            ->orderByDesc('last_message_at')
            ->cursorPaginate(30);
        $unread = $this->messaging->unreadCounts($request->user(), collect($list->items())->pluck('id'));

        return response()->json([
            'data' => collect($list->items())->map(fn (Conversation $c) => $this->json($c, $unread[$c->id] ?? 0, $request->user())),
            'meta' => ['next_cursor' => $list->nextCursor()?->encode()],
        ]);
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeAccess($request, $conversation);
        $conversation->load(['group.course', 'lastMessage.user', 'student']);
        $member = $this->messaging->member($request->user(), $conversation);

        return response()->json($this->json($conversation, $this->messaging->unreadCounts($request->user(), collect([$conversation->id]))[$conversation->id] ?? 0, $request->user()) + [
            'last_read_message_id' => $member->last_read_message_id,
            'can_moderate' => $this->messaging->canModerate($request->user(), $conversation),
        ]);
    }

    /** Messages, newest page first; pass `before` (a message id) to load older ones. */
    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeAccess($request, $conversation);
        $before = (int) $request->query('before', 0);
        $rows = Message::withTrashed()->where('conversation_id', $conversation->id)
            ->when($before, fn ($q) => $q->where('id', '<', $before))
            ->with('user.roles')
            ->orderByDesc('id')
            ->limit(31)
            ->get();

        return response()->json([
            'data' => MessageResource::collection($rows->take(30)->reverse()->values()),
            'has_more' => $rows->count() > 30,
        ]);
    }

    /** Send a message. `client_uuid` makes retries safe: the same uuid never creates two messages. */
    public function send(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorizeAccess($request, $conversation);
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'body' => ['required_without:attachment_media_id', 'nullable', 'string', 'max:4000'],
            'attachment_media_id' => ['nullable', 'integer', Rule::exists('media', 'id')->where('owner_id', $request->user()->id)->where('status', 'ready')],
        ]);

        [$message, $created] = $this->messaging->send($request->user(), $conversation, $data['client_uuid'], $data['body'] ?? null, $data['attachment_media_id'] ?? null);

        return (new MessageResource($message->load('user')))->response()->setStatusCode($created ? 201 : 200);
    }

    public function read(Request $request, Conversation $conversation): Response
    {
        $this->authorizeAccess($request, $conversation);
        $this->messaging->markRead($request->user(), $conversation, (int) $request->validate(['message_id' => ['required', 'integer']])['message_id']);

        return response()->noContent();
    }

    /** Staff: mark a support thread resolved or open. */
    public function update(Request $request, Conversation $conversation): JsonResponse
    {
        abort_unless($conversation->type === Conversation::SUPPORT && $request->user()->can('support.reply'), 403);
        $conversation->update($request->validate(['status' => ['required', 'in:open,resolved']]));

        return response()->json(['status' => $conversation->status]);
    }

    public function edit(Request $request, Message $message): MessageResource
    {
        $this->authorizeAccess($request, $message->conversation);

        return new MessageResource($this->messaging->edit($request->user(), $message, $request->validate(['body' => ['required', 'string', 'max:4000']])['body']));
    }

    public function destroy(Request $request, Message $message): Response
    {
        $this->authorizeAccess($request, $message->conversation);
        $this->messaging->delete($request->user(), $message);

        return response()->noContent();
    }

    protected function authorizeAccess(Request $request, Conversation $c): void
    {
        if (! $this->messaging->canAccess($request->user(), $c)) {
            throw new ApiError('not_found', __('Not found.'), 404);
        }
    }

    /** @return array<string, mixed> */
    protected function json(Conversation $c, int $unread, $user): array
    {
        $title = $c->type === Conversation::GROUP
            ? $c->group?->name
            : ($c->student_id === $user->id ? __('School support') : $c->student?->name);

        return [
            'id' => $c->id,
            'type' => $c->type,
            'title' => $title,
            'subtitle' => $c->type === Conversation::GROUP ? $c->group?->course?->translate('title') : null,
            'status' => $c->status,
            'unread' => $unread,
            'last_message' => $c->lastMessage ? [
                'body' => $c->lastMessage->trashed() ? null : Str::limit((string) $c->lastMessage->body, 120),
                'user' => $c->lastMessage->user?->name,
                'created_at' => $c->lastMessage->created_at->toIso8601ZuluString(),
            ] : null,
        ];
    }
}
