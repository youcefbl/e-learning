<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** A PDF stamped with one student's details (PdfStamper). */
#[Fillable(['user_id', 'media_id', 'disk', 'path', 'size'])]
class StampedFile extends Model
{
    protected static function booted(): void
    {
        static::deleting(fn (StampedFile $file) => rescue(fn () => Storage::disk($file->disk)->delete($file->path), report: false));
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }
}
