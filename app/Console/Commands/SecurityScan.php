<?php

namespace App\Console\Commands;

use App\Services\Security\SecurityFlags;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('taalim:security-scan')]
#[Description('Flag accounts with unusual use (fast viewing, many networks, device limit) for the office')]
class SecurityScan extends Command
{
    public function handle(SecurityFlags $flags): int
    {
        $this->info($flags->scan().' flag(s) raised.');

        return self::SUCCESS;
    }
}
