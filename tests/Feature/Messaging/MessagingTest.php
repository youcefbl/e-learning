<?php

use App\Events\MessageChanged;
use App\Events\MessageSent;
use App\Models\ClassGroup;
use App\Models\Conversation;
use App\Models\Enrollment;
use App\Models\Message;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    Event::fake([MessageSent::class, MessageChanged::class]);
    $this->teacher = userWithRole('teacher');
    $this->course = publish(makeCourse($this->teacher));
    $this->group = ClassGroup::query()->create(['course_id' => $this->course->id, 'teacher_id' => $this->teacher->id, 'name' => 'Groupe A']);
    $this->alice = userWithRole('student');
    $this->bob = userWithRole('student');
    foreach ([$this->alice, $this->bob] as $s) {
        Enrollment::query()->create(['user_id' => $s->id, 'course_id' => $this->course->id, 'class_group_id' => $this->group->id, 'source' => 'staff']);
    }
});

function groupChat($test): int
{
    return $test->actingAs($test->alice, 'sanctum')->getJson('/api/v1/conversations')->json('data.0.id');
}

it('creates the class chat and lists it for students and the teacher', function () {
    $this->actingAs($this->alice, 'sanctum')->getJson('/api/v1/conversations')
        ->assertOk()->assertJsonPath('data.0.type', 'group')->assertJsonPath('data.0.title', 'Groupe A');
    $this->actingAs($this->teacher, 'sanctum')->getJson('/api/v1/conversations')->assertJsonCount(1, 'data');
    $this->actingAs(userWithRole('student'), 'sanctum')->getJson('/api/v1/conversations')->assertJsonCount(0, 'data');
    expect(Conversation::query()->count())->toBe(1);
});

it('sends idempotently and broadcasts', function () {
    $id = groupChat($this);
    $uuid = (string) Str::uuid();

    $this->actingAs($this->alice, 'sanctum')->postJson("/api/v1/conversations/{$id}/messages", ['client_uuid' => $uuid, 'body' => 'Bonjour'])->assertCreated();
    $this->actingAs($this->alice, 'sanctum')->postJson("/api/v1/conversations/{$id}/messages", ['client_uuid' => $uuid, 'body' => 'Bonjour'])->assertOk();

    expect(Message::query()->count())->toBe(1);
    Event::assertDispatchedTimes(MessageSent::class, 1);
});

it('counts unread messages and clears them when read', function () {
    $id = groupChat($this);
    $last = null;
    foreach (['a', 'b', 'c'] as $body) {
        $last = $this->actingAs($this->alice, 'sanctum')->postJson("/api/v1/conversations/{$id}/messages", ['client_uuid' => (string) Str::uuid(), 'body' => $body])->json('id');
    }

    $this->actingAs($this->bob, 'sanctum')->getJson('/api/v1/conversations')->assertJsonPath('data.0.unread', 3);
    $this->actingAs($this->bob, 'sanctum')->getJson('/api/v1/me/badges')->assertJsonPath('messages', 3);
    $this->actingAs($this->alice, 'sanctum')->getJson('/api/v1/conversations')->assertJsonPath('data.0.unread', 0);

    $this->actingAs($this->bob, 'sanctum')->postJson("/api/v1/conversations/{$id}/read", ['message_id' => $last])->assertNoContent();
    $this->actingAs($this->bob, 'sanctum')->getJson('/api/v1/conversations')->assertJsonPath('data.0.unread', 0);
});

it('pages older messages', function () {
    $c = Conversation::query()->find(groupChat($this));
    foreach (range(1, 35) as $i) {
        Message::query()->create(['conversation_id' => $c->id, 'user_id' => $this->alice->id, 'client_uuid' => (string) Str::uuid(), 'body' => "m{$i}"]);
    }

    $page = $this->actingAs($this->bob, 'sanctum')->getJson("/api/v1/conversations/{$c->id}/messages")->assertJsonPath('has_more', true);
    expect($page->json('data'))->toHaveCount(30)->and($page->json('data.29.body'))->toBe('m35');

    $older = $this->actingAs($this->bob, 'sanctum')->getJson("/api/v1/conversations/{$c->id}/messages?before=".$page->json('data.0.id'));
    expect($older->json('data'))->toHaveCount(5)->and($older->json('has_more'))->toBeFalse();
});

it('keeps outsiders out', function () {
    $id = groupChat($this);
    $outsider = userWithRole('student');

    $this->actingAs($outsider, 'sanctum')->getJson("/api/v1/conversations/{$id}/messages")->assertNotFound();
    $this->actingAs($outsider, 'sanctum')->postJson("/api/v1/conversations/{$id}/messages", ['client_uuid' => (string) Str::uuid(), 'body' => 'x'])->assertNotFound();
});

it('lets authors edit for 15 minutes and teachers delete', function () {
    $id = groupChat($this);
    $msg = $this->actingAs($this->alice, 'sanctum')->postJson("/api/v1/conversations/{$id}/messages", ['client_uuid' => (string) Str::uuid(), 'body' => 'typo'])->json('id');

    $this->actingAs($this->alice, 'sanctum')->patchJson("/api/v1/messages/{$msg}", ['body' => 'fixed'])->assertOk()->assertJsonPath('edited', true);
    $this->actingAs($this->bob, 'sanctum')->deleteJson("/api/v1/messages/{$msg}")->assertForbidden();

    $this->travel(20)->minutes();
    $this->actingAs($this->alice, 'sanctum')->patchJson("/api/v1/messages/{$msg}", ['body' => 'late'])->assertForbidden();

    $this->actingAs($this->teacher, 'sanctum')->deleteJson("/api/v1/messages/{$msg}")->assertNoContent();
    $this->actingAs($this->bob, 'sanctum')->getJson("/api/v1/conversations/{$id}/messages")->assertJsonPath('data.0.deleted', true)->assertJsonPath('data.0.body', null);
    Event::assertDispatched(MessageChanged::class, fn ($e) => $e->change === 'deleted');
});

it('runs a support thread between a student and staff', function () {
    $staff = userWithRole(User::ROLE_STAFF);
    $id = $this->actingAs($this->alice, 'sanctum')->getJson('/api/v1/support/conversation')->assertOk()->assertJsonPath('type', 'support')->json('id');
    $this->actingAs($this->alice, 'sanctum')->postJson("/api/v1/conversations/{$id}/messages", ['client_uuid' => (string) Str::uuid(), 'body' => 'Problème de paiement']);

    $this->actingAs($staff, 'sanctum')->getJson('/api/v1/support/inbox')->assertJsonPath('data.0.title', $this->alice->name)->assertJsonPath('data.0.unread', 1);
    $this->actingAs($staff, 'sanctum')->postJson("/api/v1/conversations/{$id}/messages", ['client_uuid' => (string) Str::uuid(), 'body' => 'On regarde'])->assertCreated();
    $this->actingAs($staff, 'sanctum')->patchJson("/api/v1/conversations/{$id}", ['status' => 'resolved'])->assertOk();

    // Bob can't see Alice's support thread; teachers can't open the inbox.
    $this->actingAs($this->bob, 'sanctum')->getJson("/api/v1/conversations/{$id}")->assertNotFound();
    $this->actingAs($this->teacher, 'sanctum')->getJson('/api/v1/support/inbox')->assertForbidden();

    // The student writing again reopens it.
    $this->actingAs($this->alice, 'sanctum')->postJson("/api/v1/conversations/{$id}/messages", ['client_uuid' => (string) Str::uuid(), 'body' => 'Merci']);
    expect(Conversation::query()->find($id)->status)->toBe('open');
});

it('authorises broadcast channels', function () {
    $id = groupChat($this);
    config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => '1']);
    app()->forgetInstance(BroadcastManager::class);
    Broadcast::purge();
    require base_path('routes/channels.php');

    // Members get messages on their own channel; the conversation channel is for office moderators.
    $this->actingAs($this->bob, 'sanctum')->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1.2', 'channel_name' => "private-App.Models.User.{$this->bob->id}"])->assertOk();
    $this->actingAs($this->bob, 'sanctum')->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1.2', 'channel_name' => "private-conversation.{$id}"])->assertForbidden();
    $this->actingAs(userWithRole('staff'), 'sanctum')->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1.2', 'channel_name' => "private-conversation.{$id}"])->assertOk();
    $this->actingAs(userWithRole('student'), 'sanctum')->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1.2', 'channel_name' => "private-conversation.{$id}"])->assertForbidden();

    // Same rules as the chat endpoints: a confirmed email, and an active account.
    $this->bob->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($this->bob->fresh(), 'sanctum')->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1.2', 'channel_name' => "private-conversation.{$id}"])->assertForbidden();
    $this->bob->forceFill(['email_verified_at' => now(), 'is_active' => false])->save();
    $this->actingAs($this->bob->fresh(), 'sanctum')->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1.2', 'channel_name' => "private-conversation.{$id}"])->assertForbidden();
});

it('returns database notifications', function () {
    $this->alice->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'test', 'data' => ['type' => 'live.reminder', 'title' => 'Cours']]);

    $this->actingAs($this->alice, 'sanctum')->getJson('/api/v1/me/badges')->assertJsonPath('notifications', 1);
    $n = $this->actingAs($this->alice, 'sanctum')->getJson('/api/v1/notifications')->assertJsonPath('data.0.type', 'live.reminder')->json('data.0.id');
    $this->actingAs($this->alice, 'sanctum')->postJson("/api/v1/notifications/{$n}/read")->assertNoContent();
    $this->actingAs($this->alice, 'sanctum')->getJson('/api/v1/me/badges')->assertJsonPath('notifications', 0);
});

it('stops delivering a group\'s messages to a student the moment they leave it', function () {
    $id = groupChat($this);
    $channels = fn () => collect((new MessageSent(Message::query()->create([
        'conversation_id' => $id, 'user_id' => $this->teacher->id, 'client_uuid' => (string) Str::uuid(), 'body' => 'Bonjour',
    ])))->broadcastOn())->map(fn ($c) => $c->name);

    expect($channels())->toContain("private-App.Models.User.{$this->bob->id}", "private-App.Models.User.{$this->teacher->id}", "private-conversation.{$id}");

    Enrollment::query()->where('user_id', $this->bob->id)->update(['status' => 'cancelled']);
    $this->alice->forceFill(['is_active' => false])->save();

    expect($channels())->not->toContain("private-App.Models.User.{$this->bob->id}")
        ->not->toContain("private-App.Models.User.{$this->alice->id}")
        ->toContain("private-App.Models.User.{$this->teacher->id}");
});
