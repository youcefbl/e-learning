<?php

namespace App\Services\Messaging;

use App\Events\MessageChanged;
use App\Events\MessageSent;
use App\Exceptions\ApiError;
use App\Models\ClassGroup;
use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\Enrollment;
use App\Models\Message;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Class group chats (students of a group + its teachers) and support threads
 * (one per student, answered by staff with support.reply).
 */
class Messaging
{
    public const EDIT_MINUTES = 15;

    /** Group ids the user belongs to as a student or teaches. */
    public function groupIds(User $user): \Illuminate\Support\Collection
    {
        $asStudent = Enrollment::query()->where('user_id', $user->id)->where('status', '!=', 'cancelled')->whereNotNull('class_group_id')->pluck('class_group_id');
        $asTeacher = ClassGroup::query()->where('is_active', true)->where(fn ($q) => $q->where('teacher_id', $user->id)
            ->orWhereHas('course', fn ($c) => $c->where('owner_id', $user->id)->orWhereHas('teachers', fn ($t) => $t->whereKey($user->id))))->pluck('id');

        return $asStudent->merge($asTeacher)->unique()->values();
    }

    public function canAccess(User $user, Conversation $c): bool
    {
        return match ($c->type) {
            Conversation::SUPPORT => $c->student_id === $user->id || $user->can('support.reply'),
            Conversation::GROUP => $this->groupIds($user)->contains($c->class_group_id) || $user->can('groups.manage'),
            default => false,
        };
    }

    /**
     * Who receives a conversation's messages in real time, worked out when each message is sent:
     * the student of a support thread; for a group, its active students and its teachers. Someone
     * removed from the group (or disabled) stops receiving at once, even with an open connection.
     * Office staff follow through the moderators' conversation channel and the support inbox.
     *
     * @return \Illuminate\Support\Collection<int, int>
     */
    public function recipientIds(Conversation $c): \Illuminate\Support\Collection
    {
        if ($c->type === Conversation::SUPPORT) {
            return collect([(int) $c->student_id]);
        }
        $group = ClassGroup::query()->with('course.teachers:id')->find($c->class_group_id);
        if (! $group) {
            return collect();
        }
        $students = Enrollment::query()->where('class_group_id', $group->id)->where('status', '!=', 'cancelled')->pluck('user_id');
        $teachers = collect([$group->teacher_id, $group->course?->owner_id])->merge($group->course?->teachers->pluck('id') ?? []);

        return User::query()->whereIn('id', $students->merge($teachers)->filter()->unique())->where('is_active', true)->pluck('id');
    }

    /**
     * Channels a conversation's events go to: each recipient's private channel, the moderators'
     * conversation channel, and (new messages in support threads) the staff inbox.
     *
     * @return list<PrivateChannel>
     */
    public static function channelsFor(Conversation $c, bool $withInbox = false): array
    {
        $channels = app(self::class)->recipientIds($c)
            ->map(fn (int $id) => new PrivateChannel("App.Models.User.{$id}"))->values()->all();
        $channels[] = new PrivateChannel("conversation.{$c->id}");
        if ($withInbox && $c->type === Conversation::SUPPORT) {
            $channels[] = new PrivateChannel('support.inbox');
        }

        return $channels;
    }

    public function canModerate(User $user, Conversation $c): bool
    {
        return match ($c->type) {
            Conversation::SUPPORT => $user->can('support.reply'),
            Conversation::GROUP => $user->can('groups.manage') || $this->teaches($user, (int) $c->class_group_id),
            default => false,
        };
    }

    public function teaches(User $user, int $groupId): bool
    {
        return ClassGroup::query()->whereKey($groupId)->where(fn ($q) => $q->where('teacher_id', $user->id)
            ->orWhereHas('course', fn ($c) => $c->where('owner_id', $user->id)->orWhereHas('teachers', fn ($t) => $t->whereKey($user->id))))->exists();
    }

    /** The user's conversations, creating group chats on first use. */
    public function listFor(User $user): Collection
    {
        foreach ($this->groupIds($user) as $groupId) {
            Conversation::query()->firstOrCreate(['class_group_id' => $groupId], ['type' => Conversation::GROUP]);
        }

        return Conversation::query()
            ->where(fn ($q) => $q->whereIn('class_group_id', $this->groupIds($user))->orWhere('student_id', $user->id))
            ->with(['group.course', 'lastMessage.user', 'student'])
            ->orderByRaw('last_message_at DESC NULLS LAST')->orderByDesc('id')
            ->get();
    }

    public function supportFor(User $student): Conversation
    {
        return Conversation::query()->firstOrCreate(['student_id' => $student->id], ['type' => Conversation::SUPPORT]);
    }

    public function member(User $user, Conversation $c): ConversationMember
    {
        return ConversationMember::query()->firstOrCreate(['conversation_id' => $c->id, 'user_id' => $user->id]);
    }

    /** @return array<int, int> unread count per conversation id */
    public function unreadCounts(User $user, \Illuminate\Support\Collection $conversationIds): array
    {
        if ($conversationIds->isEmpty()) {
            return [];
        }

        return DB::table('messages')
            ->leftJoin('conversation_members as m', fn ($j) => $j->on('m.conversation_id', '=', 'messages.conversation_id')->where('m.user_id', $user->id))
            ->whereIn('messages.conversation_id', $conversationIds)
            ->whereNull('messages.deleted_at')
            ->where(fn ($q) => $q->whereNull('messages.user_id')->orWhere('messages.user_id', '!=', $user->id))
            ->whereRaw('messages.id > COALESCE(m.last_read_message_id, 0)')
            ->groupBy('messages.conversation_id')
            ->selectRaw('messages.conversation_id, count(*) as n')
            ->pluck('n', 'conversation_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /** Idempotent: the same client_uuid returns the message already stored. */
    public function send(User $user, Conversation $c, string $clientUuid, ?string $body, ?int $attachmentId = null): array
    {
        if ($c->type === Conversation::GROUP && ! ClassGroup::query()->whereKey($c->class_group_id)->where('is_active', true)->exists()) {
            throw new ApiError('conversation_closed', __('This group chat is closed.'), 409);
        }

        $existing = Message::withTrashed()->where('conversation_id', $c->id)->where('client_uuid', $clientUuid)->first();
        if ($existing) {
            return [$existing, false];
        }

        try {
            $message = DB::transaction(function () use ($user, $c, $clientUuid, $body, $attachmentId) {
                $m = Message::query()->create([
                    'conversation_id' => $c->id,
                    'user_id' => $user->id,
                    'client_uuid' => $clientUuid,
                    'body' => $body !== null ? trim($body) : null,
                    'attachment_media_id' => $attachmentId,
                ]);
                // Pointers only move forward: two messages saved at once can't leave an older one as "last".
                Conversation::query()->whereKey($c->id)
                    ->where(fn ($q) => $q->whereNull('last_message_id')->orWhere('last_message_id', '<', $m->id))
                    ->update(['last_message_id' => $m->id, 'last_message_at' => $m->created_at]);
                if ($c->type === Conversation::SUPPORT && $c->student_id === $user->id) {
                    // A student writing again reopens a resolved support thread.
                    Conversation::query()->whereKey($c->id)->update(['status' => 'open']);
                }
                $this->advanceRead($this->member($user, $c), $m->id);

                return $m;
            });
        } catch (UniqueConstraintViolationException $e) {
            // The same message arrived twice at once (retry on a flaky network): the other request saved it.
            $existing = Message::withTrashed()->where('conversation_id', $c->id)->where('client_uuid', $clientUuid)->first();

            return $existing ? [$existing, false] : throw $e;
        }
        $c->refresh();

        MessageSent::dispatch($message->load('user'));

        return [$message, true];
    }

    public function edit(User $user, Message $m, string $body): Message
    {
        if ($m->user_id !== $user->id || $m->created_at->lt(now()->subMinutes(self::EDIT_MINUTES))) {
            throw new ApiError('edit_not_allowed', __('Messages can be edited for :n minutes.', ['n' => self::EDIT_MINUTES]), 403);
        }
        $m->update(['body' => trim($body), 'edited_at' => now()]);
        MessageChanged::dispatch($m->load('user'), 'edited');

        return $m;
    }

    public function delete(User $user, Message $m): void
    {
        if ($m->user_id !== $user->id && ! $this->canModerate($user, $m->conversation)) {
            throw new ApiError('forbidden', __('You are not allowed to do this.'), 403);
        }
        $m->forceFill(['deleted_by' => $user->id])->save();
        $m->delete();
        MessageChanged::dispatch($m->load('user'), 'deleted');
    }

    public function markRead(User $user, Conversation $c, int $messageId): void
    {
        $this->advanceRead($this->member($user, $c), min($messageId, (int) $c->last_message_id));
    }

    /** Moves the read marker forward only, in one statement (two tabs can mark read at once). */
    protected function advanceRead(ConversationMember $member, int $messageId): void
    {
        ConversationMember::query()->whereKey($member->id)
            ->where(fn ($q) => $q->whereNull('last_read_message_id')->orWhere('last_read_message_id', '<', $messageId))
            ->update(['last_read_message_id' => $messageId]);
    }
}
