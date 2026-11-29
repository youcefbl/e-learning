<?php

namespace App\Services\Live\Providers;

use App\Models\HostingAccount;
use App\Models\LiveClass;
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

        return new MeetingDetails($id, "https://meet.example.test/{$id}", "https://meet.example.test/{$id}?host=1", '123456');
    }

    public function update(HostingAccount $account, LiveClass $class): void {}

    public function delete(HostingAccount $account, LiveClass $class): void {}

    public function hostUrl(HostingAccount $account, LiveClass $class): string
    {
        return "https://meet.example.test/{$class->provider_meeting_id}?host=1";
    }

    public function participants(HostingAccount $account, LiveClass $class): array
    {
        return [];
    }
}
