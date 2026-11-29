<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['uuid', 'owner_id', 'disk', 'path', 'original_name', 'mime', 'size', 'kind', 'status', 'meta'])]
class Media extends Model
{
    use Prunable;

    public const KINDS = [
        'video' => ['video/mp4', 'video/webm', 'video/quicktime'],
        'pdf' => ['application/pdf'],
        'image' => ['image/jpeg', 'image/png', 'image/webp'],
        'file' => [
            'application/pdf', 'application/zip', 'text/plain',
            'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'image/jpeg', 'image/png', 'audio/mpeg',
        ],
    ];

    /** Upload limits in MB per kind. */
    public const MAX_MB = ['video' => 2048, 'pdf' => 100, 'image' => 8, 'file' => 100];

    protected $attributes = ['status' => 'pending', 'meta' => null];

    protected function casts(): array
    {
        return ['meta' => 'array', 'size' => 'integer'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** Uploads never finished, or refused, are removed after a day (model:prune runs daily). */
    public function prunable(): Builder
    {
        return static::query()->whereIn('status', ['pending', 'failed'])->where('created_at', '<', now()->subDay());
    }

    protected static function booted(): void
    {
        // Students' stamped copies go with the original.
        static::deleting(fn (Media $media) => StampedFile::query()->where('media_id', $media->id)->get()->each->delete());
    }

    protected function pruning(): void
    {
        rescue(fn () => Storage::disk($this->disk)->delete($this->path), report: false);
    }

    public function isReady(): bool
    {
        return $this->status === 'ready';
    }

    /** Public images (covers) have a permanent URL; private files get a short signed one. */
    public function url(int $minutes = 30, bool $download = false): string
    {
        $disk = Storage::disk($this->disk);

        if ($this->disk === 'public_media') {
            return $disk->url($this->path);
        }

        // Never kept by the browser or a proxy: an old link should not play from a cache.
        $options = ['ResponseCacheControl' => 'private, no-store'] + ($download
            ? ['ResponseContentDisposition' => 'attachment; filename="'.addslashes($this->original_name).'"']
            : []);

        return $disk->temporaryUrl($this->path, now()->addMinutes($minutes), $options);
    }
}
