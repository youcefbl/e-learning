<?php

use App\Models\ClassGroup;
use App\Models\Enrollment;

it('shows a teacher the students of their group with progress', function () {
    $teacher = userWithRole('teacher');
    $course = publish(makeCourse($teacher));
    $group = ClassGroup::query()->create(['course_id' => $course->id, 'teacher_id' => $teacher->id, 'name' => 'A']);
    $student = userWithRole('student');
    Enrollment::query()->create(['user_id' => $student->id, 'course_id' => $course->id, 'class_group_id' => $group->id, 'source' => 'staff', 'progress_percent' => 40]);

    $this->actingAs($teacher, 'sanctum')->getJson('/api/v1/teacher/groups')->assertJsonPath('data.0.students', 1)->assertJsonPath('data.0.avg_progress', 40);
    $this->actingAs($teacher, 'sanctum')->getJson("/api/v1/teacher/groups/{$group->id}/roster")
        ->assertOk()->assertJsonPath('data.0.name', $student->name)->assertJsonPath('data.0.progress_percent', 40)
        // Decision 60: no email or phone for teachers.
        ->assertJsonMissingPath('data.0.email')->assertJsonMissingPath('data.0.phone');

    $this->actingAs(userWithRole('teacher'), 'sanctum')->getJson("/api/v1/teacher/groups/{$group->id}/roster")->assertNotFound();
});
