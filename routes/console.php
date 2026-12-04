<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Runs past GenerateChangeJob's timeout are dead (FailStaleGenerations::DEAD_AFTER_MINUTES).
Schedule::command('promobuilder:reap-stale-generations')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Consistent nightly copies of the production app databases (kept 7 days, see config).
Schedule::command('promobuilder:snapshot-app-databases')
    ->dailyAt('02:30')
    ->withoutOverlapping()
    ->onOneServer();
