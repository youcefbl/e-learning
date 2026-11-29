<?php

namespace App\Services\Live;

use App\Models\HostingAccount;
use App\Models\LiveClass;
use App\Models\User;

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

    /**
     * The student's own link (security plan S4), or null when this service or meeting has none:
     * the class's shared link is used then. Returns [link, provider's id for the registration].
     *
     * @return array{0: string, 1: ?string}|null
     */
    public function personalJoinUrl(HostingAccount $account, LiveClass $class, User $student): ?array;

    /** @return list<array{name: ?string, email: ?string, joined_at: ?string, left_at: ?string, duration_seconds: int}> */
    public function participants(HostingAccount $account, LiveClass $class): array;
}
