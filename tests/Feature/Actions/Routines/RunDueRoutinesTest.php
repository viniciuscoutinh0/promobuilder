<?php

declare(strict_types=1);

use App\Actions\Routines\RunDueRoutines;
use App\Jobs\RunRoutineJob;
use App\Models\AppRoutine;
use Illuminate\Support\Facades\Queue;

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
