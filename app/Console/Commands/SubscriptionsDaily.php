<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Notifications\SubscriptionExpiring;
use App\Services\Subscriptions\Subscriptions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

#[Signature('taalim:subscriptions-daily')]
#[Description('Expire lapsed subscriptions and send renewal reminders (runs every morning)')]
class SubscriptionsDaily extends Command
{
    public function handle(Subscriptions $subscriptions): int
    {
        $expired = $subscriptions->expireLapsed();
        $today = $subscriptions->today();
        $sent = 0;

        foreach ((array) setting('subscriptions.reminder_days') as $days) {
            $days = (int) $days;
            Subscription::query()
                ->where('status', Subscription::ACTIVE)
                ->whereDate('paid_until', $today->addDays($days)->toDateString())
                ->with(['user', 'plan'])
                ->each(function (Subscription $s) use ($days, &$sent) {
                    // Once per subscription, day count and paid date, even if the command runs twice.
                    $key = "reminder.{$s->id}.{$days}.{$s->paid_until->toDateString()}";
                    if (Cache::add($key, true, now()->addDays(2))) {
                        $s->user->notify(new SubscriptionExpiring($s, $days));
                        $sent++;
                    }
                });
        }

        $this->info("Expired: {$expired}. Reminders sent: {$sent}.");

        return self::SUCCESS;
    }
}
