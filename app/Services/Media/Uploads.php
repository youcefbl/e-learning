<?php

namespace App\Services\Media;

use App\Exceptions\ApiError;
use App\Models\Media;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Files go straight from the browser/app to object storage:
 *   1. start(): creates a pending Media row and returns a signed PUT URL (valid 30 min);
 *   2. the client PUTs the file to that URL;
 *   3. complete(): checks the object exists with the announced size and marks it ready.
 * Large videos never pass through PHP.
 */
class Uploads
{
    /** @return array{media: Media, upload: array{url: string, method: string, headers: array<string, string>}} */
    public function start(User $owner, string $kind, string $name, string $mime, int $size): array
    {
        if (! array_key_exists($kind, Media::KINDS) || ! in_array($mime, Media::KINDS[$kind], true)) {
            throw new ApiError('file_type_not_allowed', __('This type of file is not allowed here.'), 422);
        }

        if ($size <= 0 || $size > Media::MAX_MB[$kind] * 1024 * 1024) {
            throw new ApiError('file_too_large', __('The file is too large (max :mb MB).', ['mb' => Media::MAX_MB[$kind]]), 422);
        }

        $disk = $kind === 'image' ? 'public_media' : 'media';
        $uuid = (string) Str::uuid();
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION)) ?: 'bin';
        $path = sprintf('%s/%s/%s.%s', $kind, now()->format('Y/m'), $uuid, preg_replace('/[^a-z0-9]/', '', $extension));

        $media = Media::query()->create([
            'uuid' => $uuid,
            'owner_id' => $owner->id,
            'disk' => $disk,
            'path' => $path,
            'original_name' => mb_substr($name, 0, 255),
            'mime' => $mime,
            'size' => $size,
            'kind' => $kind,
            'status' => 'pending',
        ]);

        $signed = Storage::disk($disk)->temporaryUploadUrl($path, now()->addMinutes(30), [
            'ContentType' => $mime,
            ...($disk === 'public_media' ? ['ACL' => 'public-read'] : []),
        ]);

        return [
            'media' => $media,
            'upload' => [
                'url' => $signed['url'],
                'method' => 'PUT',
                'headers' => collect($signed['headers'])->map(fn ($v) => is_array($v) ? implode(', ', $v) : $v)
                    ->except(['Host', 'host'])->all(),
            ],
        ];
    }

    public function complete(Media $media): Media
    {
        if ($media->isReady()) {
            return $media;
        }

        $disk = Storage::disk($media->disk);
        if (! $disk->exists($media->path)) {
            throw new ApiError('upload_missing', __('The file did not arrive. Try uploading it again.'), 422);
        }

        $actual = $disk->size($media->path);
        if ($actual !== $media->size) {
            $media->update(['status' => 'failed']);
            throw new ApiError('upload_incomplete', __('The upload was incomplete. Try again.'), 422);
        }

        $media->update(['status' => 'ready']);

        return $media;
    }
}
