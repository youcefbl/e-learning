<?php

use App\Jobs\SyncAttendance;
use App\Jobs\SyncMeeting;
use App\Models\ClassGroup;
use App\Models\Enrollment;
use App\Models\HostingAccount;
use App\Models\LiveAttendance;
use App\Models\LiveClass;
use App\Models\LiveRegistrant;
use App\Notifications\LiveClassChanged;
use App\Notifications\LiveClassReminder;
use App\Notifications\LiveClassSyncFailed;
use App\Services\Live\LiveClasses;
use App\Services\Live\Providers;
use App\Services\Live\Providers\GoogleMeetProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Notification::fake();
    $this->teacher = userWithRole('teacher');
    $this->course = publish(makeCourse($this->teacher));
    $this->group = ClassGroup::query()->create(['course_id' => $this->course->id, 'teacher_id' => $this->teacher->id, 'name' => 'Groupe A']);
    $this->student = userWithRole('student');
    Enrollment::query()->create(['user_id' => $this->student->id, 'course_id' => $this->course->id, 'class_group_id' => $this->group->id, 'source' => 'staff']);
    $this->zoom = HostingAccount::query()->create([
        'provider' => 'zoom', 'label' => 'Zoom école', 'capacity' => 100, 'is_default' => true, 'host' => 'prof@ecole.dz',
        'credentials' => ['account_id' => 'acc', 'client_id' => 'cid', 'client_secret' => 'secret'],
    ]);
});

function fakeZoom(array $overrides = []): void
{
    Http::fake(array_merge([
        'zoom.us/oauth/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
        'api.zoom.us/v2/users/*/meetings' => Http::response(['id' => 987654321, 'join_url' => 'https://zoom.us/j/987654321?pwd=x', 'start_url' => 'https://zoom.us/s/987654321?zak=y', 'password' => 'abc123'], 201),
        'api.zoom.us/v2/meetings/*/registrants' => Http::response(['registrant_id' => 'reg1', 'join_url' => 'https://zoom.us/w/987654321?tk=personal'], 201),
        'api.zoom.us/v2/meetings/*' => Http::response([], 204),
    ], $overrides));
}

function schedule($test, array $data = [])
{
    return $test->actingAs($test->teacher, 'sanctum')->postJson('/api/v1/teacher/live-classes', array_merge([
        'class_group_id' => $test->group->id,
        'title' => 'Révision chapitre 1',
        'starts_at' => now()->addDay()->setTime(14, 0)->toIso8601String(),
        'duration_minutes' => 60,
    ], $data));
}

it('schedules a Zoom class and stores the link', function () {
    fakeZoom();

    $id = schedule($this)->assertCreated()->json('data.id');

    $class = LiveClass::query()->findOrFail($id);
    expect($class)->status->toBe('scheduled')->provider_meeting_id->toBe('987654321')->join_url->toContain('zoom.us/j/')->sync_state->toBe('synced');
    Http::assertSent(fn ($r) => str_contains($r->url(), '/users/prof%40ecole.dz/meetings') && $r['type'] === 2 && $r['duration'] === 60
        && $r['settings']['waiting_room'] === true && str_ends_with($r['start_time'], 'Z'));
});

it('refuses an overlapping class on the same account', function () {
    fakeZoom();
    schedule($this)->assertCreated();

    schedule($this, ['starts_at' => now()->addDay()->setTime(14, 30)->toIso8601String()])
        ->assertStatus(409)->assertJsonPath('error.code', 'account_busy');
});

it('warns when the group is bigger than the account allows', function () {
    fakeZoom();
    $this->zoom->update(['capacity' => 1]);

    schedule($this)->assertCreated()->assertJsonCount(1, 'warnings');
});

it('marks the class failed and tells the teacher when Zoom refuses', function () {
    fakeZoom(['api.zoom.us/v2/users/*/meetings' => Http::response(['code' => 124, 'message' => 'Invalid access token.'], 401)]);

    $id = schedule($this)->assertCreated()->json('data.id');

    $class = LiveClass::query()->find($id);
    expect($class->status)->toBe('failed')->and($class->last_error)->toContain('Invalid access token');
    Notification::assertSentTo($this->teacher, LiveClassSyncFailed::class);
    $this->actingAs($this->teacher, 'sanctum')->getJson("/api/v1/live-classes/{$id}")->assertJsonPath('sync.error', $class->last_error)->assertJsonPath('state', 'failed');
});

it('opens the join button only shortly before the start', function () {
    fakeZoom();
    $id = schedule($this)->json('data.id');
    $class = LiveClass::query()->find($id);

    $this->actingAs($this->student, 'sanctum')->postJson("/api/v1/live-classes/{$id}/join")->assertStatus(409)->assertJsonPath('error.code', 'class_upcoming');

    $this->travelTo($class->starts_at->subMinutes(10));
    $this->actingAs($this->student, 'sanctum')->getJson("/api/v1/live-classes/{$id}")->assertJsonPath('state', 'open')->assertJsonPath('can_join', true);
    // The student's own registered link (security plan S4), not the class's general one.
    $this->actingAs($this->student, 'sanctum')->postJson("/api/v1/live-classes/{$id}/join")->assertOk()->assertJsonPath('url', 'https://zoom.us/w/987654321?tk=personal');
    expect(LiveAttendance::query()->where('user_id', $this->student->id)->where('source', 'join_click')->exists())->toBeTrue();

    $this->travelTo($class->starts_at->addMinutes(90));
    $this->actingAs($this->student, 'sanctum')->postJson("/api/v1/live-classes/{$id}/join")->assertStatus(409)->assertJsonPath('error.code', 'class_ended');
});

it('gives the teacher a fresh host link', function () {
    fakeZoom(['api.zoom.us/v2/meetings/*' => Http::response(['start_url' => 'https://zoom.us/s/987654321?zak=fresh'])]);
    $class = LiveClass::query()->find(schedule($this)->json('data.id'));
    $this->travelTo($class->starts_at->subMinutes(5));

    $this->actingAs($this->teacher, 'sanctum')->postJson("/api/v1/live-classes/{$class->id}/join")->assertJsonPath('url', 'https://zoom.us/s/987654321?zak=fresh');
});

it('tells the teacher when Zoom cannot give a host link, instead of handing out the student link', function () {
    fakeZoom(['api.zoom.us/v2/meetings/*' => Http::response(['message' => 'Server error'], 500)]);
    $class = LiveClass::query()->find(schedule($this)->json('data.id'));
    $this->travelTo($class->starts_at->subMinutes(5));

    $this->actingAs($this->teacher, 'sanctum')->postJson("/api/v1/live-classes/{$class->id}/join")
        ->assertStatus(502)->assertJsonPath('error.code', 'host_link_failed');
});

it('shows the teacher how many seats the class needs against the account', function () {
    fakeZoom();
    $id = schedule($this)->json('data.id');

    $this->actingAs($this->teacher, 'sanctum')->getJson("/api/v1/live-classes/{$id}")
        ->assertJsonPath('sync.capacity', 100)->assertJsonPath('sync.participants', 2); // one student + the host
    $this->actingAs($this->student, 'sanctum')->getJson("/api/v1/live-classes/{$id}")->assertJsonMissingPath('sync');
});

it('hides classes from students outside the group', function () {
    fakeZoom();
    $id = schedule($this)->json('data.id');

    $this->actingAs(userWithRole('student'), 'sanctum')->getJson("/api/v1/live-classes/{$id}")->assertNotFound();
    $this->actingAs($this->student, 'sanctum')->getJson('/api/v1/live-classes')->assertJsonCount(1, 'data');
});

it('reschedules and cancels, telling the students', function () {
    fakeZoom();
    $id = schedule($this)->json('data.id');

    $this->actingAs($this->teacher, 'sanctum')->patchJson("/api/v1/teacher/live-classes/{$id}", ['starts_at' => now()->addDays(2)->toIso8601String()])->assertOk();
    Notification::assertSentTo($this->student, LiveClassChanged::class, fn ($n) => $n->change === 'rescheduled');
    Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_contains($r->url(), '/meetings/987654321'));

    $this->actingAs($this->teacher, 'sanctum')->postJson("/api/v1/teacher/live-classes/{$id}/cancel", ['reason' => 'Malade'])->assertNoContent();
    Notification::assertSentTo($this->student, LiveClassChanged::class, fn ($n) => $n->change === 'cancelled');
    Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), '/meetings/987654321'));
    expect(LiveClass::query()->find($id)->state())->toBe('cancelled');
});

it('does not bring back a class cancelled while Zoom was creating its meeting', function () {
    $created = false;
    fakeZoom(['api.zoom.us/v2/users/*/meetings' => function () use (&$created) {
        // The teacher cancels while the request to Zoom is in flight.
        app(LiveClasses::class)->cancel(LiveClass::query()->firstOrFail(), 'Malade');
        $created = true;

        return Http::response(['id' => 555, 'join_url' => 'https://zoom.us/j/555', 'start_url' => 'https://zoom.us/s/555'], 201);
    }]);

    $id = schedule($this)->assertCreated()->json('data.id');

    $class = LiveClass::query()->findOrFail($id);
    expect($created)->toBeTrue()
        ->and($class->status)->toBe('cancelled')
        ->and($class->state())->toBe('cancelled');
    Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), '/meetings/555'));
    $this->actingAs($this->teacher, 'sanctum')->postJson("/api/v1/teacher/live-classes/{$id}/retry")->assertStatus(409);
    expect(LiveClass::query()->find($id)->status)->toBe('cancelled');
});

it('sends the latest time to Zoom when the class is moved during the first sync', function () {
    $later = now()->addDays(3)->setTime(9, 0)->utc();
    fakeZoom(['api.zoom.us/v2/users/*/meetings' => function () use ($later) {
        $class = LiveClass::query()->firstOrFail();
        if ($class->revision === 0) {
            app(LiveClasses::class)->update($class, ['starts_at' => $later->toIso8601String()]);
        }

        return Http::response(['id' => 777, 'join_url' => 'https://zoom.us/j/777', 'start_url' => 'https://zoom.us/s/777'], 201);
    }]);

    $id = schedule($this)->assertCreated()->json('data.id');

    $class = LiveClass::query()->findOrFail($id);
    expect($class->status)->toBe('scheduled')->and($class->provider_meeting_id)->toBe('777')->and($class->sync_state)->toBe('synced');
    Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_contains($r->url(), '/meetings/777') && $r['start_time'] === $later->format('Y-m-d\\TH:i:s\\Z'));
    Http::assertSentCount(3); // token, create, update with the new time
});

it('reuses the Zoom meeting an earlier attempt created when its answer was lost', function () {
    $calls = 0;
    fakeZoom([
        'api.zoom.us/v2/users/*/meetings?*' => Http::sequence()
            ->push(['meetings' => [['id' => 111, 'topic' => 'Autre classe', 'start_time' => '2030-01-01T10:00:00Z']], 'next_page_token' => 'p2'])
            ->push(['meetings' => [['id' => 987654321, 'topic' => 'Révision chapitre 1', 'start_time' => now()->addDay()->setTime(14, 0)->utc()->format('Y-m-d\TH:i:s\Z')]]]),
        'api.zoom.us/v2/users/*/meetings' => function () use (&$calls) {
            $calls++;
            throw new ConnectionException('timed out'); // Zoom created it, the answer was lost
        },
        'api.zoom.us/v2/meetings/*' => Http::response(['id' => 987654321, 'join_url' => 'https://zoom.us/j/987654321', 'start_url' => 'https://zoom.us/s/987654321', 'password' => 'p']),
    ]);
    $id = schedule($this)->json('data.id');
    expect(LiveClass::query()->find($id))->sync_attempts->toBe(1)->provider_meeting_id->toBeNull();

    // The teacher presses Retry (which resets the error count): the earlier meeting is still found.
    $this->actingAs($this->teacher, 'sanctum')->postJson("/api/v1/teacher/live-classes/{$id}/retry")->assertOk();

    expect(LiveClass::query()->find($id))->provider_meeting_id->toBe('987654321')->status->toBe('scheduled')
        ->and($calls)->toBe(1);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'next_page_token=p2'));
});

it('brings a recovered Google event up to date before marking the class synced', function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048]);
    openssl_pkey_export($key, $pem);
    $account = HostingAccount::query()->create(['provider' => 'google', 'label' => 'Meet', 'capacity' => 100, 'host' => 'prof@ecole.dz',
        'credentials' => ['client_email' => 'sa@p.iam.gserviceaccount.com', 'private_key' => $pem]]);
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'g', 'expires_in' => 3600]),
        'www.googleapis.com/calendar/v3/calendars/primary/events?*' => Http::response(['error' => ['code' => 409]], 409),
        'www.googleapis.com/calendar/v3/calendars/primary/events/*' => Http::response(['id' => 'taalimabc', 'summary' => 'Ancien titre', 'hangoutLink' => 'https://meet.google.com/abc-defg-hij']),
    ]);

    $id = schedule($this, ['hosting_account_id' => $account->id, 'title' => 'Titre à jour'])->assertCreated()->json('data.id');

    $class = LiveClass::query()->find($id);
    expect($class)->sync_state->toBe('synced');
    Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_contains($r->url(), '/events/'.GoogleMeetProvider::eventId($class))
        && $r['summary'] === 'Titre à jour' && $r['start']['dateTime'] === $class->starts_at->utc()->toIso8601ZuluString());
});

it('does not fail a newer edit because of an error about the older one', function () {
    fakeZoom();
    $id = schedule($this)->json('data.id');
    $patches = 0;
    Http::fake(['api.zoom.us/v2/meetings/*' => function () use (&$patches, $id) {
        if (++$patches === 1) {
            // The teacher edits again while Zoom refuses the previous version.
            app(LiveClasses::class)->update(LiveClass::query()->find($id), ['title' => 'Nouveau titre']);

            return Http::response(['message' => 'Invalid field'], 400);
        }

        return Http::response([], 204);
    }]);

    app(LiveClasses::class)->update(LiveClass::query()->find($id), ['title' => 'Premier changement']);

    $class = LiveClass::query()->find($id);
    expect($class)->sync_state->toBe('synced')->status->toBe('scheduled')->sync_attempts->toBe(0)
        ->and($patches)->toBeGreaterThanOrEqual(2);
});

it('re-queues a class whose sync was lost', function () {
    fakeZoom();
    $id = schedule($this)->json('data.id');
    LiveClass::query()->whereKey($id)->update(['sync_state' => 'pending', 'updated_at' => now()->subMinutes(10)]);
    Queue::fake();

    $this->artisan('taalim:live-tick');

    Queue::assertPushed(SyncMeeting::class, fn ($job) => $job->liveClassId === $id);
});

it('uses the existing Google event when a retried creation gets "already exists"', function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048]);
    openssl_pkey_export($key, $pem);
    $account = HostingAccount::query()->create(['provider' => 'google', 'label' => 'Meet', 'capacity' => 100, 'host' => 'prof@ecole.dz',
        'credentials' => ['client_email' => 'sa@p.iam.gserviceaccount.com', 'private_key' => $pem]]);
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'g', 'expires_in' => 3600]),
        'www.googleapis.com/calendar/v3/calendars/primary/events?*' => Http::response(['error' => ['code' => 409, 'message' => 'The requested identifier already exists.']], 409),
        'www.googleapis.com/calendar/v3/calendars/primary/events/*' => Http::response(['id' => 'taalimabc', 'hangoutLink' => 'https://meet.google.com/abc-defg-hij']),
    ]);

    $id = schedule($this, ['hosting_account_id' => $account->id])->assertCreated()->json('data.id');

    $class = LiveClass::query()->find($id);
    expect($class)->status->toBe('scheduled')->join_url->toBe('https://meet.google.com/abc-defg-hij');
    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_contains($r->url(), '/events') && $r['id'] === GoogleMeetProvider::eventId($class)
        && $r['conferenceData']['createRequest']['requestId'] === 'taalim-'.$r['id']);
});

it('creates a Google Meet event with a Meet link', function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048]);
    openssl_pkey_export($key, $pem);
    HostingAccount::query()->update(['is_default' => false]);
    $google = HostingAccount::query()->create([
        'provider' => 'google', 'label' => 'Google Workspace', 'host' => 'organisateur@ecole.dz', 'is_default' => true,
        'credentials' => ['client_email' => 'taalim@project.iam.gserviceaccount.com', 'private_key' => $pem],
    ]);
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'gtok']),
        'www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response(['id' => 'evt123', 'hangoutLink' => 'https://meet.google.com/abc-defg-hij']),
    ]);

    $id = schedule($this, ['hosting_account_id' => $google->id])->assertCreated()->json('data.id');

    expect(LiveClass::query()->find($id))->join_url->toBe('https://meet.google.com/abc-defg-hij')->provider->toBe('google');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'conferenceDataVersion=1') && $r['conferenceData']['createRequest']['conferenceSolutionKey']['type'] === 'hangoutsMeet');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'oauth2.googleapis.com/token') && $r['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer');
});

it('sends reminders once and collects attendance after the class', function () {
    fakeZoom([
        'api.zoom.us/v2/report/meetings/*' => Http::response(['participants' => [
            ['name' => 'X', 'user_email' => $this->student->email, 'join_time' => '2026-01-01T10:00:00Z', 'leave_time' => '2026-01-01T10:50:00Z', 'duration' => 3000],
            ['name' => 'Invité', 'user_email' => 'yacine.other@gmail.com', 'duration' => 600],
        ]]),
    ]);
    $class = LiveClass::query()->find(schedule($this)->json('data.id'));

    $this->travelTo($class->starts_at->subMinutes(60)->subSeconds(30));
    $this->artisan('taalim:live-tick');
    $this->artisan('taalim:live-tick');
    Notification::assertSentToTimes($this->student, LiveClassReminder::class, 1);

    $this->travelTo($class->endsAt()->addMinutes(30));
    $this->artisan('taalim:live-tick');
    expect(LiveAttendance::query()->where('source', 'provider')->count())->toBe(2)
        ->and(LiveAttendance::query()->where('source', 'provider')->whereNotNull('user_id')->value('duration_seconds'))->toBe(3000);

    $this->actingAs($this->teacher, 'sanctum')->getJson("/api/v1/teacher/live-classes/{$class->id}/attendance")
        ->assertJsonPath('students.0.minutes', 50)->assertJsonPath('unmatched.0.name', 'Invité')
        // Decision 60: teachers see a masked email only.
        ->assertJsonPath('unmatched.0.email', 'ya***@gmail.com');
});

it('imports every page of a Meet report, sums sessions and leaves shared names for the teacher', function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048]);
    openssl_pkey_export($key, $pem);
    $google = HostingAccount::query()->create(['provider' => 'google', 'label' => 'Meet', 'capacity' => 100, 'host' => 'org@ecole.dz',
        'credentials' => ['client_email' => 'sa@p.iam.gserviceaccount.com', 'private_key' => $pem]]);
    $this->student->update(['name' => 'Amine Kaci']);
    $twinA = userWithRole('student', ['name' => 'Sara Haddad']);
    $twinB = userWithRole('student', ['name' => 'Sara Haddad']);
    foreach ([$twinA, $twinB] as $s) {
        Enrollment::query()->create(['user_id' => $s->id, 'course_id' => $this->course->id, 'class_group_id' => $this->group->id, 'source' => 'staff']);
    }
    $meet = 'https://meet.googleapis.com/v2/';
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'g']),
        'www.googleapis.com/calendar/v3/*' => Http::response(['id' => 'e1', 'hangoutLink' => 'https://meet.google.com/abc-defg-hij']),
        $meet.'conferenceRecords?*' => Http::response(['conferenceRecords' => [['name' => 'conferenceRecords/r1']]]),
        $meet.'conferenceRecords/r1/participants?*' => Http::sequence()
            ->push(['participants' => [['name' => 'conferenceRecords/r1/participants/p1', 'signedinUser' => ['displayName' => 'amine  KACI']]], 'nextPageToken' => 'page2'])
            ->push(['participants' => [['name' => 'conferenceRecords/r1/participants/p2', 'signedinUser' => ['displayName' => 'Sara Haddad']]]]),
        // p1 left and came back: 30 + 20 minutes, not the 60 between first arrival and last exit.
        $meet.'conferenceRecords/r1/participants/p1/participantSessions*' => Http::response(['participantSessions' => [
            ['startTime' => '2030-01-01T10:00:00Z', 'endTime' => '2030-01-01T10:30:00Z'],
            ['startTime' => '2030-01-01T10:40:00Z', 'endTime' => '2030-01-01T11:00:00Z'],
        ]]),
        $meet.'conferenceRecords/r1/participants/p2/participantSessions*' => Http::response(['participantSessions' => [
            ['startTime' => '2030-01-01T10:00:00Z', 'endTime' => '2030-01-01T11:00:00Z'],
        ]]),
    ]);
    $class = LiveClass::query()->find(schedule($this, ['hosting_account_id' => $google->id])->json('data.id'));

    (new SyncAttendance($class->id))->handle(app(Providers::class));

    $amine = LiveAttendance::query()->where('source', 'provider')->where('user_id', $this->student->id)->first();
    expect($amine->duration_seconds)->toBe(3000)
        ->and(LiveAttendance::query()->where('source', 'provider')->where('name', 'Sara Haddad')->value('user_id'))->toBeNull();

    $row = LiveAttendance::query()->where('name', 'Sara Haddad')->value('id');
    $this->actingAs($this->teacher, 'sanctum')->putJson("/api/v1/teacher/live-classes/{$class->id}/attendance/{$row}", ['user_id' => $twinB->id])
        ->assertOk()->assertJsonCount(0, 'unmatched');
    expect(LiveAttendance::query()->find($row)->user_id)->toBe($twinB->id);
    $this->actingAs($this->teacher, 'sanctum')->putJson("/api/v1/teacher/live-classes/{$class->id}/attendance/{$row}", ['user_id' => userWithRole('student')->id])
        ->assertUnprocessable();
});

it('keeps a teacher\'s manual match when the report is imported again', function () {
    fakeZoom(['api.zoom.us/v2/report/meetings/*' => Http::response(['participants' => [
        ['name' => 'Tél. de Yacine', 'user_email' => '', 'duration' => 1800],
    ]])]);
    $class = LiveClass::query()->find(schedule($this)->json('data.id'));
    (new SyncAttendance($class->id))->handle(app(Providers::class));
    $row = LiveAttendance::query()->where('source', 'provider')->value('id');
    $this->actingAs($this->teacher, 'sanctum')->putJson("/api/v1/teacher/live-classes/{$class->id}/attendance/{$row}", ['user_id' => $this->student->id])->assertOk();

    (new SyncAttendance($class->id))->handle(app(Providers::class));

    expect(LiveAttendance::query()->where('source', 'provider')->sole())
        ->user_id->toBe($this->student->id)->matched_manually->toBeTrue();
});

it('does not match a participant by name when their email belongs to nobody in the group', function () {
    fakeZoom(['api.zoom.us/v2/report/meetings/*' => Http::response(['participants' => [
        ['name' => $this->student->name, 'user_email' => 'someone.else@gmail.com', 'duration' => 600],
    ]])]);
    $class = LiveClass::query()->find(schedule($this)->json('data.id'));

    (new SyncAttendance($class->id))->handle(app(Providers::class));

    expect(LiveAttendance::query()->where('source', 'provider')->value('user_id'))->toBeNull();
});

it('shows the next class on the home screen', function () {
    fakeZoom();
    schedule($this);

    $this->actingAs($this->student, 'sanctum')->getJson('/api/v1/home')->assertJsonPath('next_live_class.title', 'Révision chapitre 1');
});

it('gives each student their own Zoom link, made once', function () {
    fakeZoom();
    $id = schedule($this)->json('data.id');
    $class = LiveClass::query()->find($id);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/meetings') && $r['settings']['approval_type'] === 1 && $r['settings']['registrants_restrict_number'] === 1);
    $this->travelTo($class->starts_at->subMinutes(5));

    foreach ([1, 2] as $attempt) {
        $this->actingAs($this->student, 'sanctum')->postJson("/api/v1/live-classes/{$id}/join")->assertOk()->assertJsonPath('url', 'https://zoom.us/w/987654321?tk=personal');
    }

    // One registration: the second join reuses the saved link.
    expect(Http::recorded(fn ($r) => str_ends_with($r->url(), '/registrants'))->count())->toBe(1);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/meetings/987654321/registrants') && $r['email'] === $this->student->email && $r['auto_approve'] === true);
    expect(LiveRegistrant::query()->where('user_id', $this->student->id)->value('join_url'))->toBe('https://zoom.us/w/987654321?tk=personal');
});

it('uses the class link for a Zoom meeting without registration', function () {
    fakeZoom(['api.zoom.us/v2/meetings/*/registrants' => Http::response(['code' => 3000, 'message' => 'Registration has not been enabled for this meeting'], 400)]);
    $id = schedule($this)->json('data.id');
    $this->travelTo(LiveClass::query()->find($id)->starts_at->subMinutes(5));

    $this->actingAs($this->student, 'sanctum')->postJson("/api/v1/live-classes/{$id}/join")->assertOk()->assertJsonPath('url', 'https://zoom.us/j/987654321?pwd=x');
});

it('says so when Zoom cannot make the student\'s link', function () {
    fakeZoom(['api.zoom.us/v2/meetings/*/registrants' => Http::response(['code' => 124, 'message' => 'Invalid access token'], 401)]);
    $id = schedule($this)->json('data.id');
    $this->travelTo(LiveClass::query()->find($id)->starts_at->subMinutes(5));

    $this->actingAs($this->student, 'sanctum')->postJson("/api/v1/live-classes/{$id}/join")->assertStatus(502)->assertJsonPath('error.code', 'join_link_failed');
});

it('gives everyone the class link when personal links are off', function () {
    config(['taalim.live.zoom_personal_links' => false]);
    fakeZoom();
    $id = schedule($this)->json('data.id');
    $this->travelTo(LiveClass::query()->find($id)->starts_at->subMinutes(5));

    $this->actingAs($this->student, 'sanctum')->postJson("/api/v1/live-classes/{$id}/join")->assertOk()->assertJsonPath('url', 'https://zoom.us/j/987654321?pwd=x');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/meetings') && ! isset($r['settings']['approval_type']));
});
