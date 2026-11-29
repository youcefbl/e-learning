<?php

namespace App\Services\Live\Providers;

use App\Models\HostingAccount;
use App\Models\LiveClass;
use App\Models\User;
use App\Services\Live\MeetingDetails;
use App\Services\Live\MeetingProvider;
use Illuminate\Support\Str;

/** "Test account": makes pretend links, for local development and demos without Zoom/Google. */
class FakeProvider implements MeetingProvider
{
    public function key(): string
    {
        return 'fake';
    }

    public function check(HostingAccount $account): void {}

    public function create(HostingAccount $account, LiveClass $class): MeetingDetails
    {
        $id = Str::lower(Str::random(10));

        return new MeetingDetails($id, self::url($id), self::url($id, host: true), '123456');
    }

    public function update(HostingAccount $account, LiveClass $class): void {}

    public function delete(HostingAccount $account, LiveClass $class): void {}

    public function hostUrl(HostingAccount $account, LiveClass $class): string
    {
        return self::url((string) $class->provider_meeting_id, host: true);
    }

    /** A page of this site that explains it is a demo, instead of a dead link. */
    public static function url(string $id, bool $host = false): string
    {
        return route('demo-meeting', ['id' => $id, ...($host ? ['host' => 1] : [])]);
    }

    /** A demo page per student, like the personal links Zoom gives. */
    public function personalJoinUrl(HostingAccount $account, LiveClass $class, User $student): ?array
    {
        return [route('demo-meeting', ['id' => (string) $class->provider_meeting_id, 'student' => $student->refCode()]), 'fake-'.$student->id];
    }

    public function participants(HostingAccount $account, LiveClass $class): array
    {
        return [];
    }
}
