<?php

use Illuminate\Support\Facades\Schedule;

// Times are in the school's time zone (Africa/Algiers).
Schedule::command('taalim:subscriptions-daily')->dailyAt('08:00')->timezone(config('taalim.default_timezone'))->withoutOverlapping()->onOneServer();
Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('model:prune')->daily();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('taalim:live-tick')->everyMinute()->withoutOverlapping()->onOneServer();
