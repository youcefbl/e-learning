<?php

namespace App\Console\Commands;

use App\Models\SignIn;
use App\Services\Auth\SignIns;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('taalim:expire-sign-ins')]
#[Description('Mark website sign-ins as ended once their session has expired (not "remember me" ones)')]
class ExpireSignIns extends Command
{
    public function handle(SignIns $service): int
    {
        // The session itself is already gone from Redis; this keeps "Where you're signed in" true.
        $idle = now()->subMinutes((int) config('session.lifetime') + 5);
        $count = 0;

        SignIn::query()->active()->where('kind', SignIn::WEB)->where('remember', false)
            ->where('last_seen_at', '<', $idle)
            ->chunkById(500, function ($chunk) use ($service, &$count) {
                foreach ($chunk as $signIn) {
                    $service->end($signIn, SignIn::EXPIRED, broadcast: false);
                    $count++;
                }
            });

        $this->info("{$count} expired.");

        return self::SUCCESS;
    }
}
