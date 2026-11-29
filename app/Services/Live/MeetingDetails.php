<?php

namespace App\Services\Live;

final readonly class MeetingDetails
{
    public function __construct(
        public string $id,
        public ?string $joinUrl,
        public ?string $hostUrl = null,
        public ?string $passcode = null,
    ) {}
}
