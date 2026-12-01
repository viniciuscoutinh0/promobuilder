<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Runs longer than GenerateChangeJob::$timeout (15 min) are dead.
Schedule::command('promobuilder:reap-stale-generations --minutes=20')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Consistent nightly copies of the production app databases (kept 7 days, see config).
Schedule::command('promobuilder:snapshot-app-databases')
    ->dailyAt('02:30')
    ->withoutOverlapping()
    ->onOneServer();
