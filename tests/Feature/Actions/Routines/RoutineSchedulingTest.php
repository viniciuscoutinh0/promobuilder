<?php

declare(strict_types=1);

use App\Actions\Routines\DisableRoutine;
use App\Actions\Routines\EnableRoutine;
use App\Actions\Routines\RunDueRoutines;
use App\Actions\Routines\SyncRoutineSchedules;
use App\Exceptions\Routines\RoutineNotFound;
use App\Jobs\RunRoutineJob;
use App\Models\AppRoutine;
use App\Models\Project;
use App\Models\Version;
use Illuminate\Support\Facades\Queue;

/**
 * A project whose published version has a routine "estoque-baixo" every day at 08:00 in Brasília.
 */
function publishedWithRoutine(string $time = '08:00'): Project
{
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create(['routines' => ['estoque-baixo' => [
        'description' => '',
        'schedule' => ['frequency' => 'daily', 'time' => $time, 'weekday' => null, 'monthDay' => null],
        'read' => ['table' => 'produtos', 'where' => []],
        'onlyWithRows' => true,
        'actions' => [],
    ]]]);
    $project->update(['published_version_id' => $version->id]);

    return $project->refresh();
}

it('turns a published routine on for its next run', function (): void {
    $this->travelTo('2026-12-15 12:00:00'); // 09:00 in Brasília
    $project = publishedWithRoutine();

    $routine = app(EnableRoutine::class)->handle($project, 'estoque-baixo', $project->owner);

    expect($routine->next_run_at->toIso8601String())->toBe('2026-12-16T11:00:00+00:00')
        ->and($routine->enabled_by)->toBe($project->owner_id)
        ->and(fn () => app(EnableRoutine::class)->handle($project, 'outra', $project->owner))->toThrow(RoutineNotFound::class);
});

it('turns a routine off', function (): void {
    $routine = AppRoutine::factory()->create();

    app(DisableRoutine::class)->handle($routine->project, $routine->name);

    expect(AppRoutine::query()->count())->toBe(0);
});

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

it('starts the routines whose time came, once, and moves them to their next run', function (): void {
    Queue::fake([RunRoutineJob::class]);
    $this->travelTo('2026-12-15 11:00:30');
    $project = publishedWithRoutine();
    $due = AppRoutine::factory()->for($project)->create(['next_run_at' => now()->subSeconds(30)]);
    AppRoutine::factory()->for($project)->create(['name' => 'depois', 'next_run_at' => now()->addHour()]);
    AppRoutine::factory()->for($project)->create(['name' => 'pausada', 'next_run_at' => null]);

    expect(app(RunDueRoutines::class)->handle())->toBe(1)
        ->and(app(RunDueRoutines::class)->handle())->toBe(0)
        ->and($due->refresh()->next_run_at->toIso8601String())->toBe('2026-12-16T11:00:00+00:00');
    Queue::assertPushed(RunRoutineJob::class, 1);
    Queue::assertPushed(RunRoutineJob::class, fn (RunRoutineJob $job): bool => $job->projectId === $project->id && $job->name === 'estoque-baixo');
});

it('pauses a due routine the published version no longer has, without running it', function (): void {
    Queue::fake([RunRoutineJob::class]);
    $project = publishedWithRoutine();
    $gone = AppRoutine::factory()->for($project)->due()->create(['name' => 'antiga']);

    expect(app(RunDueRoutines::class)->handle())->toBe(0)
        ->and($gone->refresh()->next_run_at)->toBeNull();
    Queue::assertNothingPushed();
});
