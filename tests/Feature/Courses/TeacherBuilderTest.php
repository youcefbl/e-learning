<?php

use App\Enums\CourseStatus;
use App\Filament\Resources\Courses\Pages\ListCourses;
use App\Models\Course;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->teacher = userWithRole('teacher');
});

it('lets a teacher create a course with a first module', function () {
    $this->actingAs($this->teacher, 'sanctum')
        ->postJson('/api/v1/teacher/courses', ['title' => ['ar' => 'دورتي'], 'language' => 'ar', 'level' => 'beginner'])
        ->assertCreated()
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('title.ar', 'دورتي')
        ->assertJsonCount(1, 'modules');
});

it('requires a title in the course language', function () {
    $this->actingAs($this->teacher, 'sanctum')
        ->postJson('/api/v1/teacher/courses', ['title' => ['fr' => 'Titre'], 'language' => 'ar'])
        ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['title.ar']]]);
});

it('does not let students create courses', function () {
    $this->actingAs(userWithRole('student'), 'sanctum')
        ->postJson('/api/v1/teacher/courses', ['title' => ['ar' => 'x'], 'language' => 'ar'])
        ->assertForbidden();
});

it('needs a confirmed email to build courses', function () {
    $this->actingAs(userWithRole('teacher', ['email_verified_at' => null]), 'sanctum')
        ->getJson('/api/v1/teacher/courses')
        ->assertForbidden()->assertJsonPath('error.code', 'email_unverified');
});

it('keeps teachers out of other teachers\' courses', function () {
    $course = makeCourse(userWithRole('teacher'));

    $this->actingAs($this->teacher, 'sanctum')->getJson("/api/v1/teacher/courses/{$course->id}")->assertForbidden();
    $this->actingAs($this->teacher, 'sanctum')->patchJson("/api/v1/teacher/courses/{$course->id}", ['level' => 'advanced'])->assertForbidden();
    $this->actingAs($this->teacher, 'sanctum')->getJson('/api/v1/teacher/courses')->assertJsonCount(0, 'data');
});

it('lets a co-teacher edit', function () {
    $course = makeCourse(userWithRole('teacher'));
    $course->teachers()->attach($this->teacher->id);

    $this->actingAs($this->teacher, 'sanctum')->patchJson("/api/v1/teacher/courses/{$course->id}", ['level' => 'advanced'])
        ->assertOk()->assertJsonPath('level', 'advanced');
});

it('adds lessons, cleans their HTML and updates the totals', function () {
    $course = makeCourse($this->teacher, lessons: 0);
    $module = $course->modules()->first();

    $lesson = $this->actingAs($this->teacher, 'sanctum')->postJson("/api/v1/teacher/modules/{$module->id}/lessons", [
        'title' => 'Intro',
        'body' => '<p onclick="steal()">Hello <script>alert(1)</script><a href="javascript:x()">x</a><strong>bold</strong></p>',
        'duration_seconds' => 300,
    ])->assertCreated()->json();

    expect($lesson['body'])->not->toContain('script')->not->toContain('onclick')->not->toContain('javascript:')->toContain('<strong>bold</strong>');
    expect($course->fresh())->lessons_count->toBe(1)->duration_seconds->toBe(300);
});

it('saves a new order, moving a lesson to another module', function () {
    $course = makeCourse($this->teacher, lessons: 2);
    $m1 = $course->modules()->first();
    $m2 = $course->modules()->create(['title' => 'M2', 'sort' => 1]);
    [$l1, $l2] = $m1->lessons()->pluck('id')->all();

    $this->actingAs($this->teacher, 'sanctum')->putJson("/api/v1/teacher/courses/{$course->id}/order", ['modules' => [
        ['id' => $m2->id, 'lessons' => [$l2]],
        ['id' => $m1->id, 'lessons' => [$l1]],
    ]])->assertNoContent();

    expect($m2->fresh()->sort)->toBe(0)
        ->and(\App\Models\Lesson::find($l2)->module_id)->toBe($m2->id);
});

it('rejects an order that includes another course\'s lessons', function () {
    $course = makeCourse($this->teacher);
    $other = makeCourse(userWithRole('teacher'));
    $m = $course->modules()->first();

    $this->actingAs($this->teacher, 'sanctum')->putJson("/api/v1/teacher/courses/{$course->id}/order", ['modules' => [
        ['id' => $m->id, 'lessons' => [...$m->lessons()->pluck('id'), $other->lessons()->first()->id]],
    ]])->assertStatus(422);
});

it('sends a course for review only when it has lessons', function () {
    $empty = makeCourse($this->teacher, lessons: 0);
    $ready = makeCourse($this->teacher);

    $this->actingAs($this->teacher, 'sanctum')->postJson("/api/v1/teacher/courses/{$empty->id}/submit")
        ->assertStatus(422)->assertJsonPath('error.code', 'course_empty');
    $this->actingAs($this->teacher, 'sanctum')->postJson("/api/v1/teacher/courses/{$ready->id}/submit")
        ->assertOk()->assertJsonPath('status', 'review');
});

it('lets teachers delete drafts but not published courses', function () {
    $draft = makeCourse($this->teacher);
    $live = publish(makeCourse($this->teacher));

    $this->actingAs($this->teacher, 'sanctum')->deleteJson("/api/v1/teacher/courses/{$draft->id}")->assertNoContent();
    $this->actingAs($this->teacher, 'sanctum')->deleteJson("/api/v1/teacher/courses/{$live->id}")->assertForbidden();
});

it('shows courses waiting for review to admins and publishes them', function () {
    $course = makeCourse($this->teacher);
    $course->forceFill(['status' => CourseStatus::Review])->save();

    $this->actingAs(userWithRole(User::ROLE_ADMIN));
    Livewire::test(ListCourses::class)
        ->assertCanSeeTableRecords([$course])
        ->callTableAction('publish', $course);

    expect($course->fresh())->status->toBe(CourseStatus::Published)->published_at->not->toBeNull();
});

it('sends a course back with a note', function () {
    $course = makeCourse($this->teacher);
    $course->forceFill(['status' => CourseStatus::Review])->save();

    $this->actingAs(userWithRole(User::ROLE_ADMIN));
    Livewire::test(ListCourses::class)->callTableAction('reject', $course, ['note' => 'Ajoutez une vidéo.']);

    expect($course->fresh())->status->toBe(CourseStatus::Draft)->review_note->toBe('Ajoutez une vidéo.');
    $this->actingAs($this->teacher, 'sanctum')->getJson("/api/v1/teacher/courses/{$course->id}")->assertJsonPath('review_note', 'Ajoutez une vidéo.');
});
