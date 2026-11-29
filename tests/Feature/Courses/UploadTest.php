<?php

use App\Models\Media;
use App\Services\Media\Uploads;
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
    expect($media->disk)->toBe('media')->and($media->path)->toStartWith('incoming/video/')->toEndWith('.mp4');

    // Not uploaded yet.
    $this->actingAs($this->teacher, 'sanctum')->postJson("/api/v1/uploads/{$media->uuid}/complete")
        ->assertStatus(422)->assertJsonPath('error.code', 'upload_missing');

    Storage::disk('media')->put($media->path, "\0\0\0\x0cftypmp4"); // 11 bytes, a real MP4 header
    $this->actingAs($this->teacher, 'sanctum')->postJson("/api/v1/uploads/{$media->uuid}/complete")
        ->assertOk()->assertJsonPath('status', 'ready');

    // The checked file lives at a key the signed upload URL cannot write.
    $final = $media->fresh()->path;
    expect($final)->toStartWith('video/')->and($final)->not->toBe($media->path);
    Storage::disk('media')->assertMissing($media->path);
    Storage::disk('media')->put($media->path, 'replaced by a second PUT');
    expect(Storage::disk('media')->get($final))->toBe("\0\0\0\x0cftypmp4");
    $this->actingAs($this->teacher, 'sanctum')->postJson("/api/v1/uploads/{$media->uuid}/complete")->assertOk();
    expect(Storage::disk('media')->get($final))->toBe("\0\0\0\x0cftypmp4");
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

it('refuses a file whose content is not what its type says, and deletes it', function () {
    $uuid = $this->actingAs($this->teacher, 'sanctum')->postJson('/api/v1/uploads', [
        'kind' => 'pdf', 'name' => 'cours.pdf', 'mime' => 'application/pdf', 'size' => 15,
    ])->json('media.uuid');
    $media = Media::query()->where('uuid', $uuid)->first();
    Storage::disk('media')->put($media->path, 'MZ not a pdf!!!'); // 15 bytes, but not a PDF

    $this->actingAs($this->teacher, 'sanctum')->postJson("/api/v1/uploads/{$uuid}/complete")
        ->assertStatus(422)->assertJsonPath('error.code', 'file_type_mismatch');
    expect($media->fresh()->status)->toBe('failed');
    Storage::disk('media')->assertMissing($media->path);
});

it('stages images privately, then re-encodes them into the public bucket without EXIF', function () {
    $img = imagecreatetruecolor(3000, 1500);
    ob_start();
    imagejpeg($img);
    $jpeg = ob_get_clean();
    // A fake EXIF block (APP1) right after the JPEG start marker.
    $exif = "\xFF\xE1".pack('n', 20).'Exif'."\0\0".'GPS-SECRET';
    $jpeg = substr($jpeg, 0, 2).$exif.substr($jpeg, 2);

    $start = $this->actingAs(userWithRole('student'), 'sanctum')->postJson('/api/v1/uploads', [
        'kind' => 'image', 'name' => 'moi.jpg', 'mime' => 'image/jpeg', 'size' => strlen($jpeg),
    ])->assertCreated()->json();
    $media = Media::query()->where('uuid', $start['media']['uuid'])->first();
    expect($media->disk)->toBe('media')->and($media->path)->toStartWith('incoming/image/');
    Storage::disk('media')->put($media->path, $jpeg);

    $this->actingAs($media->owner, 'sanctum')->postJson("/api/v1/uploads/{$media->uuid}/complete")->assertOk()->assertJsonPath('status', 'ready');

    $media->refresh();
    expect($media->disk)->toBe('public_media')->and($media->path)->toStartWith('image/')
        ->and($media->meta)->toMatchArray(['width' => 2560, 'height' => 1280]);
    Storage::disk('media')->assertMissing('incoming/'.$media->path);
    Storage::disk('media')->assertMissing($media->path);
    expect(Storage::disk('public_media')->get($media->path))->not->toContain('GPS-SECRET');
});

it('refuses an image that cannot be decoded', function () {
    $bytes = "\xFF\xD8\xFF\xE0 broken jpeg";
    $uuid = $this->actingAs($this->teacher, 'sanctum')->postJson('/api/v1/uploads', [
        'kind' => 'image', 'name' => 'x.jpg', 'mime' => 'image/jpeg', 'size' => strlen($bytes),
    ])->json('media.uuid');
    Storage::disk('media')->put(Media::query()->where('uuid', $uuid)->value('path'), $bytes);

    $this->actingAs($this->teacher, 'sanctum')->postJson("/api/v1/uploads/{$uuid}/complete")->assertStatus(422)->assertJsonPath('error.code', 'image_invalid');
});

it('limits unfinished uploads per person and prunes abandoned ones', function () {
    $student = userWithRole('student');
    foreach (range(1, Uploads::MAX_PENDING) as $i) {
        $this->actingAs($student, 'sanctum')->postJson('/api/v1/uploads', ['kind' => 'image', 'name' => "{$i}.jpg", 'mime' => 'image/jpeg', 'size' => 10])->assertCreated();
    }
    $this->actingAs($student, 'sanctum')->postJson('/api/v1/uploads', ['kind' => 'image', 'name' => 'x.jpg', 'mime' => 'image/jpeg', 'size' => 10])
        ->assertStatus(429)->assertJsonPath('error.code', 'too_many_uploads');

    $this->travel(2)->days();
    $this->artisan('model:prune', ['--model' => [Media::class]]);
    expect(Media::query()->where('owner_id', $student->id)->count())->toBe(0);
});

it('binds the exact size into the signed upload', function () {
    $sizes = [];
    Storage::disk('media')->buildTemporaryUploadUrlsUsing(function ($path, $expiration, $options) use (&$sizes) {
        $sizes[] = $options['ContentLength'] ?? null;

        return ['url' => "https://s3.test/{$path}", 'headers' => ['Content-Type' => 'video/mp4', 'Content-Length' => '42', 'Host' => 's3.test']];
    });

    $this->actingAs($this->teacher, 'sanctum')->postJson('/api/v1/uploads', ['kind' => 'video', 'name' => 'v.mp4', 'mime' => 'video/mp4', 'size' => 42])
        ->assertCreated()->assertJsonMissingPath('upload.headers.Content-Length')->assertJsonMissingPath('upload.headers.Host');
    expect($sizes)->toBe([42]);
});
