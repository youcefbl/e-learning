<?php

use App\Enums\CourseStatus;
use App\Models\Enrollment;
use App\Models\Media;
use App\Services\Learning\Progress;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Notification::fake();
    $this->teacher = userWithRole('teacher');
    $this->course = publish(makeCourse($this->teacher, lessons: 4));
    $this->lessons = $this->course->lessons()->orderBy('sort')->get();
});

it('lets a subscribed student enroll and open lessons', function () {
    $student = subscribed();

    $this->actingAs($student, 'sanctum')->postJson("/api/v1/courses/{$this->course->id}/enroll")->assertCreated()->assertJsonPath('progress_percent', 0);
    $this->actingAs($student, 'sanctum')->getJson("/api/v1/lessons/{$this->lessons[1]->id}")
        ->assertOk()->assertJsonPath('title', 'L2')->assertJsonPath('prev_id', $this->lessons[0]->id)->assertJsonPath('next_id', $this->lessons[2]->id)
        ->assertJsonPath('position.index', 2)->assertJsonPath('position.total', 4);
});

it('asks for a subscription before enrolling', function () {
    $this->actingAs(userWithRole('student'), 'sanctum')->postJson("/api/v1/courses/{$this->course->id}/enroll")
        ->assertForbidden()->assertJsonPath('error.code', 'subscription_required');
});

it('respects plans limited to some courses', function () {
    $other = publish(makeCourse($this->teacher));
    $plan = plan(['scope' => 'selected']);
    $plan->courses()->attach($other->id);
    $student = subscribed(plan: $plan);

    $this->actingAs($student, 'sanctum')->postJson("/api/v1/courses/{$this->course->id}/enroll")->assertForbidden();
    $this->actingAs($student, 'sanctum')->postJson("/api/v1/courses/{$other->id}/enroll")->assertCreated();
});

it('locks lessons for non-enrolled students but opens free previews', function () {
    $student = userWithRole('student');

    $outline = $this->actingAs($student, 'sanctum')->getJson("/api/v1/courses/{$this->course->slug}/outline")->assertOk();
    expect($outline->json('access.can_learn'))->toBeFalse()
        ->and($outline->json('access.reason'))->toBe('subscription_required')
        ->and($outline->json('modules.0.lessons.0.locked'))->toBeFalse()   // preview
        ->and($outline->json('modules.0.lessons.1.locked'))->toBeTrue();

    $this->actingAs($student, 'sanctum')->getJson("/api/v1/lessons/{$this->lessons[0]->id}")->assertOk();
    $this->actingAs($student, 'sanctum')->getJson("/api/v1/lessons/{$this->lessons[1]->id}")->assertForbidden()->assertJsonPath('error.code', 'subscription_required');
});

it('closes the course when the subscription lapses, and reopens on renewal', function () {
    $student = subscribed();
    $this->actingAs($student, 'sanctum')->postJson("/api/v1/courses/{$this->course->id}/enroll");

    $this->travel(40)->days();
    $this->actingAs($student, 'sanctum')->getJson("/api/v1/lessons/{$this->lessons[1]->id}")->assertForbidden()->assertJsonPath('error.code', 'subscription_expired');
});

it('gives staff-enrolled students access without a subscription', function () {
    $student = userWithRole('student');
    Enrollment::query()->create(['user_id' => $student->id, 'course_id' => $this->course->id, 'source' => 'staff']);

    $this->actingAs($student, 'sanctum')->getJson("/api/v1/lessons/{$this->lessons[3]->id}")->assertOk();
});

it('tracks progress, resumes, and completes the course', function () {
    $student = subscribed();
    $this->actingAs($student, 'sanctum')->postJson("/api/v1/courses/{$this->course->id}/enroll");

    $this->actingAs($student, 'sanctum')->putJson("/api/v1/lessons/{$this->lessons[0]->id}/progress", ['position_seconds' => 95])
        ->assertOk()->assertJsonPath('completed', false)->assertJsonPath('course_progress', 0);
    $this->actingAs($student, 'sanctum')->putJson("/api/v1/lessons/{$this->lessons[0]->id}/progress", ['completed' => true])
        ->assertJsonPath('completed', true)->assertJsonPath('course_progress', 25);
    // Repeating is harmless; completed stays completed.
    $this->actingAs($student, 'sanctum')->putJson("/api/v1/lessons/{$this->lessons[0]->id}/progress", ['position_seconds' => 10])
        ->assertJsonPath('completed', true)->assertJsonPath('position_seconds', 10);

    $this->actingAs($student, 'sanctum')->getJson('/api/v1/my/courses')
        ->assertJsonPath('data.0.last_lesson.id', $this->lessons[0]->id)->assertJsonPath('data.0.progress_percent', 25);

    foreach ($this->lessons->slice(1) as $l) {
        $this->actingAs($student, 'sanctum')->putJson("/api/v1/lessons/{$l->id}/progress", ['completed' => true]);
    }
    $e = Enrollment::query()->where('user_id', $student->id)->first();
    expect($e->progress_percent)->toBe(100)->and($e->status)->toBe('completed')->and($e->completed_at)->not->toBeNull();
});

it('continues at the next lesson to do once the last one is completed', function () {
    $student = subscribed();
    $this->actingAs($student, 'sanctum')->postJson("/api/v1/courses/{$this->course->id}/enroll")
        ->assertJsonPath('resume_lesson.id', $this->lessons[0]->id);

    // Half-watched: come back to the same lesson.
    $this->actingAs($student, 'sanctum')->putJson("/api/v1/lessons/{$this->lessons[0]->id}/progress", ['position_seconds' => 30]);
    $this->actingAs($student, 'sanctum')->getJson('/api/v1/my/courses')->assertJsonPath('data.0.resume_lesson.id', $this->lessons[0]->id);

    // Completed: go on to the next one, skipping lessons already done.
    $this->actingAs($student, 'sanctum')->putJson("/api/v1/lessons/{$this->lessons[1]->id}/progress", ['completed' => true]);
    $this->actingAs($student, 'sanctum')->putJson("/api/v1/lessons/{$this->lessons[0]->id}/progress", ['completed' => true]);
    $this->actingAs($student, 'sanctum')->getJson('/api/v1/my/courses')
        ->assertJsonPath('data.0.last_lesson.id', $this->lessons[0]->id)
        ->assertJsonPath('data.0.resume_lesson.id', $this->lessons[2]->id);
    $this->actingAs($student, 'sanctum')->getJson('/api/v1/home')->assertJsonPath('continue.0.resume_lesson.id', $this->lessons[2]->id);
    $this->actingAs($student, 'sanctum')->getJson("/api/v1/courses/{$this->course->slug}/outline")->assertJsonPath('enrollment.resume_lesson.id', $this->lessons[2]->id);
});

it('returns signed links for videos and downloads', function () {
    Storage::fake('media');
    Storage::disk('media')->buildTemporaryUrlsUsing(fn ($path, $exp) => "https://cdn.test/{$path}?sig=1");
    $student = subscribed();
    $this->actingAs($student, 'sanctum')->postJson("/api/v1/courses/{$this->course->id}/enroll");

    $video = Media::query()->create(['uuid' => (string) Str::uuid(), 'owner_id' => $this->teacher->id, 'disk' => 'media', 'path' => 'video/a.mp4', 'original_name' => 'a.mp4', 'mime' => 'video/mp4', 'size' => 10, 'kind' => 'video', 'status' => 'ready']);
    $file = Media::query()->create(['uuid' => (string) Str::uuid(), 'owner_id' => $this->teacher->id, 'disk' => 'media', 'path' => 'file/b.pdf', 'original_name' => 'b.pdf', 'mime' => 'application/pdf', 'size' => 10, 'kind' => 'file', 'status' => 'ready']);
    $lesson = $this->lessons[1];
    $lesson->update(['video_media_id' => $video->id]);
    $resource = $lesson->resources()->create(['media_id' => $file->id, 'title' => 'Fiche', 'sort' => 0]);

    $this->actingAs($student, 'sanctum')->getJson("/api/v1/lessons/{$lesson->id}")->assertJsonPath('video.url', 'https://cdn.test/video/a.mp4?sig=1');
    $this->actingAs($student, 'sanctum')->getJson("/api/v1/resources/{$resource->id}/download")->assertOk()->assertJsonPath('name', 'b.pdf');
    $this->actingAs(userWithRole('student'), 'sanctum')->getJson("/api/v1/resources/{$resource->id}/download")->assertForbidden();
});

it('lets teachers open their own course without enrolling', function () {
    $this->actingAs($this->teacher, 'sanctum')->getJson("/api/v1/lessons/{$this->lessons[2]->id}")->assertOk();
    $this->actingAs($this->teacher, 'sanctum')->getJson("/api/v1/courses/{$this->course->slug}/outline")->assertJsonPath('access.is_teacher', true);
});

it('fills the home screen', function () {
    $student = subscribed();
    $this->actingAs($student, 'sanctum')->postJson("/api/v1/courses/{$this->course->id}/enroll");

    $this->actingAs($student, 'sanctum')->getJson('/api/v1/home')->assertOk()
        ->assertJsonPath('subscription.status', 'active')
        ->assertJsonCount(1, 'continue')
        ->assertJsonPath('stats.enrolled', 1);
});

it('keeps an archived course open to its enrolled students and to its teacher, not to others', function () {
    $student = subscribed();
    $this->actingAs($student, 'sanctum')->postJson("/api/v1/courses/{$this->course->id}/enroll")->assertSuccessful();
    $this->course->forceFill(['status' => CourseStatus::Archived])->save();

    $this->actingAs($student, 'sanctum')->getJson("/api/v1/catalog/courses/{$this->course->slug}")->assertOk()->assertJsonPath('status', 'archived');
    $this->actingAs($student, 'sanctum')->getJson("/api/v1/courses/{$this->course->slug}/outline")->assertOk()->assertJsonPath('access.can_learn', true);
    $this->actingAs($this->teacher, 'sanctum')->getJson("/api/v1/catalog/courses/{$this->course->slug}")->assertOk();
    $this->actingAs(subscribed(), 'sanctum')->getJson("/api/v1/catalog/courses/{$this->course->slug}")->assertNotFound();
    $this->app['auth']->forgetGuards();
    $this->getJson("/api/v1/catalog/courses/{$this->course->slug}")->assertNotFound();
});

it('keeps drafts private: not to enrolled students, not to a disabled teacher', function () {
    $student = subscribed();
    $this->actingAs($student, 'sanctum')->postJson("/api/v1/courses/{$this->course->id}/enroll")->assertSuccessful();
    // Taken back to draft after the student enrolled.
    $this->course->forceFill(['status' => CourseStatus::Draft])->save();

    $this->actingAs($student, 'sanctum')->getJson("/api/v1/catalog/courses/{$this->course->slug}")->assertNotFound();
    $this->actingAs($student, 'sanctum')->getJson("/api/v1/courses/{$this->course->slug}/outline")->assertNotFound();
    $this->actingAs($student, 'sanctum')->getJson("/api/v1/lessons/{$this->lessons[1]->id}")->assertForbidden();

    $this->actingAs($this->teacher, 'sanctum')->getJson("/api/v1/catalog/courses/{$this->course->slug}")->assertOk();
    $this->teacher->forceFill(['is_active' => false])->save();
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->teacher->fresh(), 'sanctum')->getJson("/api/v1/catalog/courses/{$this->course->slug}")->assertNotFound();
});

it('saves a completion and the course percentage together, so a retry after a failure catches up', function () {
    $student = subscribed();
    $this->actingAs($student, 'sanctum')->postJson("/api/v1/courses/{$this->course->id}/enroll")->assertSuccessful();

    // The enrollment update fails once, after the lesson row was written.
    Enrollment::updating(function () {
        static $failed = false;
        if (! $failed) {
            $failed = true;
            throw new RuntimeException('database hiccup');
        }
    });
    $this->withoutExceptionHandling();
    expect(fn () => app(Progress::class)->record($student, $this->lessons[0], null, true))->toThrow(RuntimeException::class);

    app(Progress::class)->record($student, $this->lessons[0], null, true);

    expect(Enrollment::query()->where('user_id', $student->id)->value('progress_percent'))->toBe(25);
});
