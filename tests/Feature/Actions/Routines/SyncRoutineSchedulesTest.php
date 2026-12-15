<?php

declare(strict_types=1);

use App\Actions\Routines\SyncRoutineSchedules;
use App\Models\AppRoutine;

it('follows the published version: a new time moves the next run, a routine it lacks pauses', function (): void {
    $this->travelTo('2026-12-15 12:00:00');
    $project = publishedWithRoutine('18:30');
    $kept = AppRoutine::factory()->for($project)->create(['next_run_at' => now()->addHour()]);
    $gone = AppRoutine::factory()->for($project)->create(['name' => 'antiga']);

    app(SyncRoutineSchedules::class)->handle($project);
    expect($kept->refresh()->next_run_at->toIso8601String())->toBe('2026-12-15T21:30:00+00:00')
        ->and($gone->refresh()->next_run_at)->toBeNull();

    $project->update(['published_version_id' => null]);
    app(SyncRoutineSchedules::class)->handle($project->refresh());
    expect($kept->refresh()->next_run_at)->toBeNull();
});

it('keeps the turn of a run already due when the app is published again', function (): void {
    $this->travelTo('2026-12-15 11:00:20'); // 08:00:20 in Brasília
    $project = publishedWithRoutine();
    $due = AppRoutine::factory()->for($project)->create(['next_run_at' => '2026-12-15 11:00:00']);

    app(SyncRoutineSchedules::class)->handle($project);

    expect($due->refresh()->next_run_at->toIso8601String())->toBe('2026-12-15T11:00:00+00:00');
});
