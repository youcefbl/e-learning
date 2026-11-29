<?php

namespace App\Services\Media;

use App\Exceptions\ApiError;
use App\Models\Media;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Files go straight from the browser/app to object storage:
 *   1. start(): creates a pending Media row and returns a signed PUT URL (valid 30 min), bound
 *      to the announced type and exact size;
 *   2. the client PUTs the file to that URL, at an `incoming/` key in the private bucket;
 *   3. complete(): copies the object to its final key, which no signed URL can write, and checks
 *      that copy: size, and real type from its first bytes. What is published is exactly what was
 *      checked, even if the signed URL is used again before it expires. Images are decoded,
 *      size-checked and re-encoded (dropping EXIF data such as GPS position) into the public
 *      bucket. Anything that fails is deleted.
 * Large videos never pass through PHP. Pending uploads older than a day are pruned (Media::prunable).
 */
class Uploads
{
    /** Unfinished uploads one person may have at a time. */
    public const MAX_PENDING = 20;

    /** Images are scaled down to this longest side when published. */
    public const IMAGE_MAX_SIDE = 2560;

    /** Refuse images that would take too much memory to decode (width × height). */
    public const IMAGE_MAX_PIXELS = 40_000_000;

    /** Real file signatures and the declared types each one may be. */
    protected const SIGNATURES = [
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'pdf' => ['application/pdf'],
        'mp4' => ['video/mp4', 'video/quicktime'],
        'webm' => ['video/webm'],
        'zip' => ['application/zip', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'ole' => ['application/msword', 'application/vnd.ms-powerpoint', 'application/vnd.ms-excel'],
        'mp3' => ['audio/mpeg'],
        'text' => ['text/plain'],
    ];

    /** @return array{media: Media, upload: array{url: string, method: string, headers: array<string, string>}} */
    public function start(User $owner, string $kind, string $name, string $mime, int $size): array
    {
        if (! array_key_exists($kind, Media::KINDS) || ! in_array($mime, Media::KINDS[$kind], true)) {
            throw new ApiError('file_type_not_allowed', __('This type of file is not allowed here.'), 422);
        }

        if ($size <= 0 || $size > Media::MAX_MB[$kind] * 1024 * 1024) {
            throw new ApiError('file_too_large', __('The file is too large (max :mb MB).', ['mb' => Media::MAX_MB[$kind]]), 422);
        }

        if (Media::query()->where('owner_id', $owner->id)->where('status', 'pending')->where('created_at', '>', now()->subDay())->count() >= self::MAX_PENDING) {
            throw new ApiError('too_many_uploads', __('Finish or cancel your other uploads first.'), 429);
        }

        $uuid = (string) Str::uuid();
        $extension = preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo($name, PATHINFO_EXTENSION))) ?: 'bin';
        // The browser may only write this staging key; complete() copies it to the final key.
        $path = sprintf('incoming/%s/%s/%s.%s', $kind, now()->format('Y/m'), $uuid, $extension);

        $media = Media::query()->create([
            'uuid' => $uuid,
            'owner_id' => $owner->id,
            'disk' => 'media',
            'path' => $path,
            'original_name' => mb_substr($name, 0, 255),
            'mime' => $mime,
            'size' => $size,
            'kind' => $kind,
            'status' => 'pending',
        ]);

        // Type and length are part of the signature: the storage refuses a different file.
        $signed = Storage::disk('media')->temporaryUploadUrl($path, now()->addMinutes(30), [
            'ContentType' => $mime,
            'ContentLength' => $size,
        ]);

        return [
            'media' => $media,
            'upload' => [
                'url' => $signed['url'],
                'method' => 'PUT',
                // The browser sets Host and Content-Length itself (and refuses them from scripts).
                'headers' => collect($signed['headers'])->map(fn ($v) => is_array($v) ? implode(', ', $v) : $v)
                    ->reject(fn ($v, $k) => in_array(strtolower((string) $k), ['host', 'content-length'], true))->all(),
            ],
        ];
    }

    public function complete(Media $media): Media
    {
        // A refused file is marked failed in the same transaction; the error is thrown after commit.
        $result = DB::transaction(function () use ($media) {
            try {
                return $this->finish(Media::query()->lockForUpdate()->findOrFail($media->id));
            } catch (ApiError $e) {
                return $e;
            }
        });
        if ($result instanceof ApiError) {
            throw $result;
        }

        return $result;
    }

    /** Runs under a lock on the media row: one completion at a time (a double tap must not publish twice). */
    protected function finish(Media $media): Media
    {
        if ($media->isReady()) {
            return $media;
        }

        $disk = Storage::disk($media->disk);
        if (! $disk->exists($media->path)) {
            throw new ApiError('upload_missing', __('The file did not arrive. Try uploading it again.'), 422);
        }

        // Freeze the bytes: everything below reads the copy, which the signed URL cannot replace.
        $incoming = $media->path;
        if (str_starts_with($incoming, 'incoming/')) {
            $final = substr($incoming, strlen('incoming/'));
            $disk->copy($incoming, $final);
            $disk->delete($incoming);
            $media->update(['path' => $final]);
        }

        if ($disk->size($media->path) !== $media->size) {
            $this->reject($media);
            throw new ApiError('upload_incomplete', __('The upload was incomplete. Try again.'), 422);
        }

        $type = $this->sniff($this->head($media));
        if (! $type || ! in_array($media->mime, self::SIGNATURES[$type], true)) {
            $this->reject($media);
            throw new ApiError('file_type_mismatch', __('This file is not what its name says. Export it again as a real :type file.', ['type' => strtoupper(pathinfo($media->original_name, PATHINFO_EXTENSION) ?: $media->kind)]), 422);
        }

        if ($media->kind === 'image') {
            return $this->publishImage($media);
        }

        $media->update(['status' => 'ready']);

        return $media;

    }

    protected function head(Media $media): string
    {
        $stream = Storage::disk($media->disk)->readStream($media->path);
        try {
            return (string) fread($stream, 4096);
        } finally {
            fclose($stream);
        }
    }

    /** The file's real type from its first bytes, or null if it is none we accept. */
    public function sniff(string $head): ?string
    {
        return match (true) {
            str_starts_with($head, "\xFF\xD8\xFF") => 'jpeg',
            str_starts_with($head, "\x89PNG\r\n\x1A\n") => 'png',
            str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP' => 'webp',
            str_starts_with($head, '%PDF-') => 'pdf',
            in_array(substr($head, 4, 4), ['ftyp', 'moov', 'mdat', 'wide', 'free'], true) => 'mp4',
            str_starts_with($head, "\x1A\x45\xDF\xA3") => 'webm',
            str_starts_with($head, "PK\x03\x04") => 'zip',
            str_starts_with($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") => 'ole',
            str_starts_with($head, 'ID3') || (strlen($head) > 1 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0) => 'mp3',
            $head !== '' && ! str_contains($head, "\0") && mb_check_encoding(mb_strcut($head, 0, 4000, 'UTF-8'), 'UTF-8') => 'text',
            default => null,
        };
    }

    /** Decodes, checks and re-encodes an image, then moves it to the public bucket. */
    protected function publishImage(Media $media): Media
    {
        $bytes = Storage::disk($media->disk)->get($media->path);
        $info = @getimagesizefromstring($bytes);
        if (! $info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::IMAGE_MAX_PIXELS) {
            $this->reject($media);
            throw new ApiError('image_invalid', __('This image could not be read, or it is too big. Use a JPEG, PNG or WebP photo.'), 422);
        }
        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            $this->reject($media);
            throw new ApiError('image_invalid', __('This image could not be read, or it is too big. Use a JPEG, PNG or WebP photo.'), 422);
        }

        [$w, $h] = [$info[0], $info[1]];
        $scale = min(1, self::IMAGE_MAX_SIDE / max($w, $h));
        if ($scale < 1) {
            $image = imagescale($image, (int) round($w * $scale), (int) round($h * $scale)) ?: $image;
            [$w, $h] = [imagesx($image), imagesy($image)];
        }

        ob_start();
        match ($media->mime) {
            'image/png' => (imagesavealpha($image, true) && imagepng($image, null, 6)),
            'image/webp' => imagewebp($image, null, 85),
            default => imagejpeg($image, null, 85),
        };
        $clean = (string) ob_get_clean();
        imagedestroy($image);

        $publicPath = $media->path;
        Storage::disk('public_media')->put($publicPath, $clean, ['visibility' => 'public', 'ContentType' => $media->mime]);
        Storage::disk($media->disk)->delete($media->path);

        $media->update([
            'disk' => 'public_media',
            'path' => $publicPath,
            'size' => strlen($clean),
            'status' => 'ready',
            'meta' => array_merge($media->meta ?? [], ['width' => $w, 'height' => $h]),
        ]);

        return $media;
    }

    /** A rejected upload is deleted from storage and marked failed. */
    protected function reject(Media $media): void
    {
        rescue(fn () => Storage::disk($media->disk)->delete($media->path), report: false);
        $media->update(['status' => 'failed']);
    }
}
