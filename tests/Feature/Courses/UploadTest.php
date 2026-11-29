<?php

use App\Models\Media;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    foreach (['media', 'public_media'] as $disk) {
        Storage::fake($disk);
        Storage::disk($disk)->buildTemporaryUploadUrlsUsing(fn ($path) => ['url' => "https://s3.test/{$path}", 'headers' => ['Content-Type' => 'video/mp4']]);
    }
    $this->teacher = userWithRole('teacher');
});

it('gives a signed upload URL and confirms the upload', function () {
    $start = $this->actingAs($this->teacher, 'sanctum')->postJson('/api/v1/uploads', [
        'kind' => 'video', 'name' => 'cours 1.mp4', 'mime' => 'video/mp4', 'size' => 11,
    ])->assertCreated()->assertJsonPath('upload.method', 'PUT')->assertJsonPath('media.status', 'pending')->json();

    $media = Media::query()->where('uuid', $start['media']['uuid'])->firstOrFail();
    expect($media->disk)->toBe('media')->and($media->path)->toStartWith('video/')->toEndWith('.mp4');

    // Not uploaded yet.
    $this->actingAs($this->teacher, 'sanctum')->postJson("/api/v1/uploads/{$media->uuid}/complete")
        ->assertStatus(422)->assertJsonPath('error.code', 'upload_missing');

    Storage::disk('media')->put($media->path, 'hello video');
    $this->actingAs($this->teacher, 'sanctum')->postJson("/api/v1/uploads/{$media->uuid}/complete")
        ->assertOk()->assertJsonPath('status', 'ready');
});

it('marks a truncated upload as failed', function () {
    $uuid = $this->actingAs($this->teacher, 'sanctum')->postJson('/api/v1/uploads', [
        'kind' => 'pdf', 'name' => 'a.pdf', 'mime' => 'application/pdf', 'size' => 1000,
    ])->json('media.uuid');
    $media = Media::query()->where('uuid', $uuid)->first();
    Storage::disk('media')->put($media->path, 'short');

    $this->actingAs($this->teacher, 'sanctum')->postJson("/api/v1/uploads/{$uuid}/complete")->assertStatus(422)->assertJsonPath('error.code', 'upload_incomplete');
    expect($media->fresh()->status)->toBe('failed');
});

it('refuses wrong types and oversized files', function () {
    $this->actingAs($this->teacher, 'sanctum')->postJson('/api/v1/uploads', ['kind' => 'video', 'name' => 'x.exe', 'mime' => 'application/x-msdownload', 'size' => 10])
        ->assertStatus(422)->assertJsonPath('error.code', 'file_type_not_allowed');
    $this->actingAs($this->teacher, 'sanctum')->postJson('/api/v1/uploads', ['kind' => 'image', 'name' => 'x.jpg', 'mime' => 'image/jpeg', 'size' => 50 * 1024 * 1024])
        ->assertStatus(422)->assertJsonPath('error.code', 'file_too_large');
});

it('lets students upload only images', function () {
    $student = userWithRole('student');
    $this->actingAs($student, 'sanctum')->postJson('/api/v1/uploads', ['kind' => 'video', 'name' => 'x.mp4', 'mime' => 'video/mp4', 'size' => 10])->assertForbidden();
    $this->actingAs($student, 'sanctum')->postJson('/api/v1/uploads', ['kind' => 'image', 'name' => 'me.jpg', 'mime' => 'image/jpeg', 'size' => 10])->assertCreated();
});

it('does not let a teacher attach someone else\'s file to a lesson', function () {
    $other = userWithRole('teacher');
    $media = Media::query()->create(['uuid' => (string) Str::uuid(), 'owner_id' => $other->id, 'disk' => 'media', 'path' => 'video/x.mp4', 'original_name' => 'x.mp4', 'mime' => 'video/mp4', 'size' => 1, 'kind' => 'video', 'status' => 'ready']);
    $lesson = makeCourse($this->teacher)->lessons()->first();

    $this->actingAs($this->teacher, 'sanctum')->patchJson("/api/v1/teacher/lessons/{$lesson->id}", ['video_media_id' => $media->id])->assertStatus(422);
});

it('adds a downloadable file to a lesson, named after the file when no title is given', function () {
    $media = Media::query()->create(['uuid' => (string) Str::uuid(), 'owner_id' => $this->teacher->id, 'disk' => 'media', 'path' => 'file/x.pdf', 'original_name' => 'exercices.pdf', 'mime' => 'application/pdf', 'size' => 10, 'kind' => 'file', 'status' => 'ready']);
    $lesson = makeCourse($this->teacher)->lessons()->first();

    $this->actingAs($this->teacher, 'sanctum')->postJson("/api/v1/teacher/lessons/{$lesson->id}/resources", ['media_id' => $media->id])
        ->assertOk()->assertJsonPath('resources.0.title', 'exercices.pdf');
});
