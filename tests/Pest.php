<?php

use App\Enums\CourseStatus;
use App\Models\Course;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        $this->seed(RolesAndPermissionsSeeder::class);
        app()->setLocale('en');
    })
    ->in('Feature');

function userWithRole(string $role, array $attributes = []): User
{
    return tap(User::factory()->create($attributes), fn (User $u) => $u->assignRole($role));
}

/** Headers that make Sanctum treat the request as coming from the website (cookie session). */
function spaHeaders(): array
{
    return ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/app', 'Accept' => 'application/json'];
}

function plan(array $attrs = []): \App\Models\Plan
{
    return \App\Models\Plan::query()->create(array_merge(['name' => ['fr' => 'Mensuel', 'ar' => 'شهري'], 'price' => 2500, 'duration_months' => 1], $attrs));
}

/** A student with a paid subscription to $plan (all courses by default). */
function subscribed(?\App\Models\User $student = null, ?\App\Models\Plan $plan = null): \App\Models\User
{
    $student ??= userWithRole('student');
    $sub = app(\App\Services\Subscriptions\Subscriptions::class)->create($student, $plan ?? plan());
    app(\App\Services\Subscriptions\Subscriptions::class)->recordPayment($sub, ['amount' => 2500, 'method' => 'cash']);

    return $student;
}

function makeCourse(User $teacher, array $attrs = [], int $lessons = 2): Course
{
    $course = Course::query()->create(array_merge([
        'title' => ['ar' => 'دورة', 'fr' => 'Cours'],
        'summary' => ['fr' => 'Résumé'],
        'language' => 'fr',
        'level' => 'beginner',
        'owner_id' => $teacher->id,
    ], $attrs));
    $course->teachers()->attach($teacher->id);
    $module = $course->modules()->create(['title' => 'M1', 'sort' => 0]);
    foreach ($lessons > 0 ? range(1, $lessons) : [] as $i) {
        $module->lessons()->create(['course_id' => $course->id, 'title' => "L{$i}", 'duration_seconds' => 600, 'sort' => $i, 'is_preview' => $i === 1]);
    }

    return $course->fresh();
}

function publish(Course $course): Course
{
    $course->forceFill(['status' => CourseStatus::Published, 'published_at' => now()])->save();

    return $course;
}

