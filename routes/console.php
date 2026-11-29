<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Times are in the school's time zone (Africa/Algiers).
Schedule::command('taalim:subscriptions-daily')->dailyAt('08:00')->timezone(config('taalim.default_timezone'))->withoutOverlapping()->onOneServer();
Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('model:prune')->daily();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('taalim:expire-sign-ins')->hourly()->onOneServer();
Schedule::command('taalim:security-scan')->everyTenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('taalim:live-tick')->everyMinute()->withoutOverlapping()->onOneServer();

// Heartbeat for /health/full: proves the scheduler is running.
Schedule::call(fn () => Cache::forever('health.scheduler', now()->timestamp))->everyMinute()->name('health-heartbeat')->onOneServer();
