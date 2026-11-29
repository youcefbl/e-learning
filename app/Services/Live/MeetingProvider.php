<?php

namespace App\Services\Live;

use App\Models\HostingAccount;
use App\Models\LiveClass;

/**
 * One meeting service (Zoom, Google Meet, ...). Implementations call the provider's
 * API and throw MeetingProviderException with a readable message on failure.
 */
interface MeetingProvider
{
    public function key(): string;

    /** Check the credentials work (Admin → Hosting accounts → Test). */
    public function check(HostingAccount $account): void;

    public function create(HostingAccount $account, LiveClass $class): MeetingDetails;

    public function update(HostingAccount $account, LiveClass $class): void;

    public function delete(HostingAccount $account, LiveClass $class): void;

    /** A fresh link that opens the meeting as host (Zoom start links expire after 2 hours). */
    public function hostUrl(HostingAccount $account, LiveClass $class): string;

    /** @return list<array{name: ?string, email: ?string, joined_at: ?string, left_at: ?string, duration_seconds: int}> */
    public function participants(HostingAccount $account, LiveClass $class): array;
}
