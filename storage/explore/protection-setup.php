<?php
// Gives the demo student's first enrolled lesson the fixture video and PDF (security plan S2/S3 check).
// php artisan tinker --execute="require base_path('storage/explore/protection-setup.php');"  — changes demo data.
use App\Models\Enrollment;
use App\Models\Media;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

$student = User::query()->where('email', 'student@demo.test')->firstOrFail();
$enrollment = Enrollment::query()->where('user_id', $student->id)->where('status', 'active')->with('course.modules.lessons')->firstOrFail();
$lesson = $enrollment->course->modules->first()->lessons->first();
$owner = $enrollment->course->owner_id;
$make = function (string $file, string $kind, string $mime) use ($owner) {
    $path = "{$kind}/explore-".Str::random(6).'-'.basename($file);
    Storage::disk('media')->put($path, file_get_contents(base_path("storage/explore/fixtures/{$file}")));
    return Media::query()->create(['uuid' => (string) Str::uuid(), 'owner_id' => $owner, 'disk' => 'media', 'path' => $path,
        'original_name' => $file, 'mime' => $mime, 'size' => Storage::disk('media')->size($path), 'kind' => $kind, 'status' => 'ready']);
};
$lesson->update(['video_media_id' => $make('lesson.mp4', 'video', 'video/mp4')->id, 'pdf_media_id' => $make('exercices.pdf', 'pdf', 'application/pdf')->id, 'duration_seconds' => 5]);
echo "lesson {$lesson->id}\n";
