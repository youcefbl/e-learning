<?php

use App\Models\ClassGroup;
use App\Models\Enrollment;
use App\Models\HostingAccount;
use App\Models\LiveAttendance;
use App\Models\LiveClass;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Subscriptions\Subscriptions;
use Illuminate\Support\Facades\Notification;

/*
 * Joining a live class follows the same entitlement as the course's lessons: a current paid
 * subscription covering the course, or an enrollment granted at the office. The schedule stays
 * visible either way.
 */

beforeEach(function () {
    Notification::fake();
    $this->teacher = userWithRole('teacher');
    $this->course = publish(makeCourse($this->teacher));
    $this->group = ClassGroup::query()->create(['course_id' => $this->course->id, 'teacher_id' => $this->teacher->id, 'name' => 'Groupe A']);
    HostingAccount::query()->create(['provider' => 'fake', 'label' => 'Test', 'capacity' => 100, 'is_default' => true, 'credentials' => []]);
    $id = $this->actingAs($this->teacher, 'sanctum')->postJson('/api/v1/teacher/live-classes', [
        'class_group_id' => $this->group->id,
        'title' => 'Révision',
        'starts_at' => now()->addDay()->setTime(14, 0)->toIso8601String(),
        'duration_minutes' => 60,
    ])->assertCreated()->json('data.id');
    $this->class = LiveClass::query()->findOrFail($id);
});

function member(User $student, ClassGroup $group, string $source = 'subscription'): User
{
    Enrollment::query()->create(['user_id' => $student->id, 'course_id' => $group->course_id, 'class_group_id' => $group->id, 'source' => $source]);

    return $student;
}

function tryJoin($test, User $student)
{
    $test->travelTo($test->class->starts_at->subMinutes(5));

    return $test->actingAs($student, 'sanctum')->postJson("/api/v1/live-classes/{$test->class->id}/join");
}

it('lets a student with a current subscription join', function () {
    $student = member(subscribed(), $this->group);

    tryJoin($this, $student)->assertOk()->assertJsonStructure(['url']);
    $this->actingAs($student, 'sanctum')->getJson("/api/v1/live-classes/{$this->class->id}")->assertJsonPath('can_join', true)->assertJsonPath('access', null);
});

it('refuses the link to a group member who never paid, but keeps the class visible', function () {
    $student = member(userWithRole('student'), $this->group);
    $this->travelTo($this->class->starts_at->subMinutes(5));

    $this->actingAs($student, 'sanctum')->getJson("/api/v1/live-classes/{$this->class->id}")
        ->assertOk()->assertJsonPath('can_join', false)->assertJsonPath('access', 'subscription_required');
    $this->actingAs($student, 'sanctum')->postJson("/api/v1/live-classes/{$this->class->id}/join")
        ->assertForbidden()->assertJsonPath('error.code', 'subscription_required');
    expect(LiveAttendance::query()->where('user_id', $student->id)->exists())->toBeFalse();
});

it('refuses the link once the subscription has expired', function () {
    $student = member(subscribed(), $this->group);
    $this->travel(40)->days();
    app(Subscriptions::class)->expireLapsed();
    $this->class->update(['starts_at' => now()->addHour()]);

    tryJoin($this, $student)->assertForbidden()->assertJsonPath('error.code', 'subscription_expired');
});

it('refuses the link after the only payment is refunded', function () {
    $student = member(subscribed(), $this->group);
    app(Subscriptions::class)->refund(Payment::query()->where('user_id', $student->id)->firstOrFail(), 'Erreur');

    // No paid time is left at all, so it reads as "subscribe" rather than "renew".
    tryJoin($this, $student)->assertForbidden()->assertJsonPath('error.code', 'subscription_required');
});

it('still lets a student join after cancelling, until the paid date', function () {
    $student = member(subscribed(), $this->group);
    app(Subscriptions::class)->cancel(Subscription::query()->where('user_id', $student->id)->firstOrFail());

    tryJoin($this, $student)->assertOk();
});

it('lets a student enrolled by the office join without a subscription', function () {
    $student = member(userWithRole('student'), $this->group, 'staff');

    tryJoin($this, $student)->assertOk();
});

it('hides the class from a paying student of another group', function () {
    $other = ClassGroup::query()->create(['course_id' => $this->course->id, 'teacher_id' => $this->teacher->id, 'name' => 'Groupe B']);
    $student = member(subscribed(), $other);

    tryJoin($this, $student)->assertNotFound();
});

it('lets the teacher start the class whatever their subscription', function () {
    tryJoin($this, $this->teacher)->assertOk();
});
