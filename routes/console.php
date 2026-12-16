<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Fails answers whose run died or whose job was lost (ages in FailStaleGenerations).
Schedule::command('promobuilder:reap-stale-generations')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Consistent nightly copies of the production app databases (retention in config).
Schedule::command('promobuilder:snapshot-app-databases')
    ->dailyAt('02:30')
    ->withoutOverlapping()
    ->onOneServer();

// App emails: the log keeps 90 days and nothing of the body; lost attachments go too (ADR 0012).
Schedule::command('promobuilder:prune-email-sends')
    ->dailyAt('03:15')
    ->withoutOverlapping()
    ->onOneServer();

// Análises: page views keep 90 days, then only their daily totals stay (AppPageView::KEEP_DAYS).
Schedule::command('promobuilder:prune-app-page-views')
    ->dailyAt('03:20')
    ->withoutOverlapping()
    ->onOneServer();

// Deck export files no download serves any more (DeckExports::KEEP_SECONDS, ADR 0016).
Schedule::command('promobuilder:prune-deck-exports')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Scheduled deck deliveries (ADR 0017).
Schedule::command('promobuilder:run-deck-schedules')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

// Build folders of versions no host serves and the publish dialog no longer offers.
Schedule::command('promobuilder:prune-builds')
    ->dailyAt('03:45')
    ->withoutOverlapping()
    ->onOneServer();

// Routine runs keep 90 days (RoutineRun::KEEP_DAYS).
Schedule::command('promobuilder:prune-routine-runs')
    ->dailyAt('03:25')
    ->withoutOverlapping()
    ->onOneServer();

// App routines (ADR 0022).
Schedule::command('promobuilder:run-routines')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();
