<?php

use App\Filament\Resources\SecurityFlags\Pages\ListSecurityFlags;
use App\Filament\Resources\SecurityFlags\SecurityFlagResource;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\RelationManagers\ContentAccessRelationManager;
use App\Filament\Resources\Users\UserResource;
use App\Models\ContentAccess;
use App\Models\Lesson;
use App\Models\LessonResource;
use App\Models\Media;
use App\Models\SecurityFlag;
use App\Models\StampedFile;
use App\Models\User;
use App\Services\Security\PdfStamper;
use App\Services\Security\SecurityFlags;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
| Security plan S2-A and S3: short video links, per-account limits, the access log, flags for
| the office, pausing an account's lessons, and each student's own stamped PDF.
*/

beforeEach(function () {
    Storage::fake('media');
    Storage::disk('media')->buildTemporaryUrlsUsing(fn ($path, $expiration, $options) => "https://cdn.test/{$path}?expires=".$expiration->getTimestamp().'&cc='.urlencode($options['ResponseCacheControl'] ?? ''));
    $this->teacher = userWithRole(User::ROLE_TEACHER);
    $this->course = publish(makeCourse($this->teacher, lessons: 5));
    $this->lessons = $this->course->lessons()->orderBy('sort')->get();
    $this->student = subscribed(userWithRole(User::ROLE_STUDENT, ['phone' => '0555 12 34 56']));
    $this->actingAs($this->student, 'sanctum')->postJson("/api/v1/courses/{$this->course->id}/enroll")->assertCreated();
});

function media(User $owner, string $kind, string $mime, string $path, string $contents = 'x'): Media
{
    Storage::disk('media')->put($path, $contents);

    return Media::query()->create(['uuid' => (string) Str::uuid(), 'owner_id' => $owner->id, 'disk' => 'media', 'path' => $path,
        'original_name' => basename($path), 'mime' => $mime, 'size' => strlen($contents), 'kind' => $kind, 'status' => 'ready']);
}

function openLesson(User $user, Lesson $lesson)
{
    return test()->actingAs($user, 'sanctum')->getJson("/api/v1/lessons/{$lesson->id}");
}

it('gives a 10-minute video link that is never cached, and a watermark naming the account', function () {
    $video = media($this->teacher, 'video', 'video/mp4', 'video/a.mp4');
    $this->lessons[0]->update(['video_media_id' => $video->id]);

    $res = openLesson($this->student, $this->lessons[0])->assertOk();

    parse_str(parse_url($res->json('video.url'), PHP_URL_QUERY), $query);
    expect((int) $query['expires'])->toBeLessThanOrEqual(now()->addMinutes(10)->getTimestamp())
        ->and($query['cc'])->toBe('private, no-store')
        ->and($res->json('video.expires_in'))->toBe(600)
        ->and($res->json('watermark'))->toContain($this->student->name)->toContain('3456')->toContain($this->student->fresh()->ref_code);
});

it('does not put a PDF link in the lesson', function () {
    $pdf = media($this->teacher, 'pdf', 'application/pdf', 'pdf/a.pdf');
    $this->lessons[0]->update(['pdf_media_id' => $pdf->id]);

    openLesson($this->student, $this->lessons[0])->assertOk()
        ->assertJsonPath('pdf.name', 'a.pdf')->assertJsonMissingPath('pdf.url');
});

it('logs what a student opens, once per item an hour', function () {
    openLesson($this->student, $this->lessons[0])->assertOk();
    openLesson($this->student, $this->lessons[0])->assertOk();
    openLesson($this->student, $this->lessons[1])->assertOk();

    expect(ContentAccess::query()->where('user_id', $this->student->id)->where('kind', 'lesson')->pluck('lesson_id')->all())
        ->toBe([$this->lessons[0]->id, $this->lessons[1]->id]);
});

it('stops a student who opens too many different lessons in an hour, and flags the account', function () {
    setting_set(['security.lessons_per_hour' => 3]);

    foreach ($this->lessons->take(3) as $lesson) {
        openLesson($this->student, $lesson)->assertOk();
    }
    openLesson($this->student, $this->lessons[3])->assertStatus(429)->assertJsonPath('error.code', 'content_limit');
    // Lessons already opened stay open.
    openLesson($this->student, $this->lessons[0])->assertOk();

    expect(SecurityFlag::query()->open()->where('user_id', $this->student->id)->value('rule'))->toBe(SecurityFlag::LIMIT_REACHED);
    expect(ContentAccess::query()->where('kind', 'limit')->count())->toBe(1);

    $this->travel(61)->minutes();
    openLesson($this->student, $this->lessons[3])->assertOk();
});

it('does not limit or log teachers', function () {
    setting_set(['security.lessons_per_hour' => 1]);
    foreach ($this->lessons as $lesson) {
        openLesson($this->teacher, $lesson)->assertOk();
    }
    expect(ContentAccess::query()->count())->toBe(0);
});

it('limits files per day across PDFs and downloads', function () {
    setting_set(['security.files_per_day' => 1]);
    $a = LessonResource::query()->create(['lesson_id' => $this->lessons[0]->id, 'media_id' => media($this->teacher, 'file', 'application/zip', 'file/a.zip')->id, 'title' => 'A']);
    $b = LessonResource::query()->create(['lesson_id' => $this->lessons[0]->id, 'media_id' => media($this->teacher, 'file', 'application/zip', 'file/b.zip')->id, 'title' => 'B']);

    $this->actingAs($this->student, 'sanctum')->getJson("/api/v1/resources/{$a->id}/download")->assertOk()->assertJsonPath('expires_in', 120);
    $this->actingAs($this->student, 'sanctum')->getJson("/api/v1/resources/{$b->id}/download")->assertStatus(429)->assertJsonPath('error.code', 'content_limit');
});

it('pauses access to lessons for a frozen account', function () {
    $this->student->forceFill(['content_frozen_at' => now()])->save();

    openLesson($this->student, $this->lessons[0])->assertForbidden()->assertJsonPath('error.code', 'content_frozen');
    $this->actingAs($this->student, 'sanctum')->getJson('/api/v1/me')->assertOk();
});

it('freezes content on a flag when the setting is on', function () {
    setting_set(['security.lessons_per_hour' => 1, 'security.freeze_on_flag' => true]);
    openLesson($this->student, $this->lessons[0])->assertOk();
    openLesson($this->student, $this->lessons[1])->assertStatus(429);

    expect($this->student->fresh()->content_frozen_at)->not->toBeNull();
    openLesson($this->student, $this->lessons[0])->assertForbidden();
});

it('stamps each student\'s own copy of a PDF', function () {
    $original = app(PdfStamper::class)->stampPdf('Original page', 'Original');
    $pdf = media($this->teacher, 'pdf', 'application/pdf', 'pdf/course.pdf', $original);
    $this->lessons[0]->update(['pdf_media_id' => $pdf->id]);

    $res = $this->actingAs($this->student, 'sanctum')->getJson("/api/v1/lessons/{$this->lessons[0]->id}/pdf")->assertOk()
        ->assertJsonPath('name', 'course.pdf')->assertJsonPath('expires_in', 120);

    $stamped = StampedFile::query()->where('user_id', $this->student->id)->where('media_id', $pdf->id)->firstOrFail();
    expect($res->json('url'))->toContain($stamped->path)->not->toContain('pdf/course.pdf');

    $file = Storage::disk('media')->path($stamped->path);
    expect(Process::run(['qpdf', '--check', $file])->successful())->toBeTrue();
    // qpdf compresses the stamp: uncompress to read the text.
    $plain = tempnam(sys_get_temp_dir(), 'pdf');
    Process::run(['qpdf', '--stream-data=uncompress', $file, $plain])->throw();
    expect(file_get_contents($plain))->toContain($this->student->email)->toContain('Ref '.$this->student->fresh()->ref_code)->toContain('Original page');
    unlink($plain);

    // The same copy is reused.
    $this->actingAs($this->student, 'sanctum')->getJson("/api/v1/lessons/{$this->lessons[0]->id}/pdf")->assertOk();
    expect(StampedFile::query()->count())->toBe(1);
})->skip(fn () => ! Process::run(['qpdf', '--version'])->successful(), 'qpdf is not installed');

it('gives the original PDF when it cannot be stamped, instead of locking the student out', function () {
    $pdf = media($this->teacher, 'pdf', 'application/pdf', 'pdf/broken.pdf', 'not a pdf');
    $this->lessons[0]->update(['pdf_media_id' => $pdf->id]);

    $this->actingAs($this->student, 'sanctum')->getJson("/api/v1/lessons/{$this->lessons[0]->id}/pdf")->assertOk()
        ->assertJsonPath('url', fn ($url) => str_contains($url, 'pdf/broken.pdf'));
});

it('refuses the PDF of a lesson the student cannot open', function () {
    $other = publish(makeCourse($this->teacher, ['slug' => 'other'], lessons: 2));
    $lesson = $other->lessons()->where('is_preview', false)->firstOrFail();
    $lesson->update(['pdf_media_id' => media($this->teacher, 'pdf', 'application/pdf', 'pdf/x.pdf')->id]);
    $outsider = userWithRole(User::ROLE_STUDENT);

    $this->actingAs($outsider, 'sanctum')->getJson("/api/v1/lessons/{$lesson->id}/pdf")->assertForbidden();
});

it('flags fast viewing and use from many networks', function () {
    foreach ($this->lessons as $lesson) {
        $lesson->update(['duration_seconds' => 3600, 'video_media_id' => media($this->teacher, 'video', 'video/mp4', "video/{$lesson->id}.mp4")->id]);
    }
    setting_set(['security.flag_networks_per_day' => 3]);
    foreach ($this->lessons->take(4) as $i => $lesson) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"]);
        openLesson($this->student, $lesson)->assertOk();
    }

    expect(app(SecurityFlags::class)->scan())->toBe(2);
    expect(SecurityFlag::query()->where('user_id', $this->student->id)->pluck('rule')->sort()->values()->all())
        ->toBe([SecurityFlag::FAST_VIEWING, SecurityFlag::MANY_NETWORKS]);

    // Not again within a day.
    expect(app(SecurityFlags::class)->scan())->toBe(0);
});

it('lets the office close a flag and pause the account', function () {
    $flag = app(SecurityFlags::class)->raise($this->student, SecurityFlag::FAST_VIEWING, ['videos' => 9, 'minutes' => 400]);
    $this->actingAs(userWithRole(User::ROLE_STAFF));

    Livewire::test(ListSecurityFlags::class)
        ->assertCanSeeTableRecords([$flag])
        ->callTableAction('review', $flag, ['shared' => true, 'pause' => true, 'note' => 'Shared in a Telegram group']);

    expect($flag->fresh()->status)->toBe(SecurityFlag::RESOLVED)
        ->and($this->student->fresh()->content_frozen_at)->not->toBeNull();
});

it('shows the flags to office staff only', function () {
    $this->actingAs($this->teacher);
    expect(SecurityFlagResource::canViewAny())->toBeFalse();
    // The web guard: beforeEach made Sanctum the default guard.
    $this->actingAs(userWithRole(User::ROLE_STAFF), 'web');
    expect(SecurityFlagResource::canViewAny())->toBeTrue();
    $this->get('/admin/accounts-to-check')->assertOk();
});

it('opens the user page with sign-ins and opened content, and finds a student by reference', function () {
    openLesson($this->student, $this->lessons[0])->assertOk();
    $code = $this->student->refCode();
    $this->actingAs(userWithRole(User::ROLE_ADMIN), 'web');

    $this->get(UserResource::getUrl('edit', ['record' => $this->student]))->assertOk();
    Livewire::test(ContentAccessRelationManager::class, ['ownerRecord' => $this->student, 'pageClass' => EditUser::class])
        ->assertCanSeeTableRecords($this->student->contentAccess);
    Livewire::test(ListUsers::class)->searchTable($code)
        ->assertCanSeeTableRecords([$this->student])->assertCanNotSeeTableRecords([$this->teacher]);
});

it('lets the teacher make the lesson PDF view only', function () {
    $pdf = media($this->teacher, 'pdf', 'application/pdf', 'pdf/v.pdf');
    $lesson = $this->lessons[0];
    $lesson->update(['pdf_media_id' => $pdf->id]);

    $this->actingAs($this->teacher, 'sanctum')->patchJson("/api/v1/teacher/lessons/{$lesson->id}", ['pdf_view_only' => true])
        ->assertOk()->assertJsonPath('pdf_view_only', true);

    openLesson($this->student, $lesson)->assertJsonPath('pdf.view_only', true);
    $this->actingAs($this->student, 'sanctum')->getJson("/api/v1/lessons/{$lesson->id}/pdf")->assertOk()->assertJsonPath('view_only', true);
});
