<?php

declare(strict_types=1);

use App\Actions\Routines\EnableRoutine;
use App\Exceptions\Routines\RoutineNotFound;

it('turns a published routine on for its next run', function (): void {
    $this->travelTo('2026-12-15 12:00:00'); // 09:00 in Brasília
    $project = publishedWithRoutine();

    $routine = app(EnableRoutine::class)->handle($project, 'estoque-baixo', $project->owner);

    expect($routine->next_run_at->toIso8601String())->toBe('2026-12-16T11:00:00+00:00')
        ->and($routine->enabled_by)->toBe($project->owner_id)
        ->and(fn () => app(EnableRoutine::class)->handle($project, 'outra', $project->owner))->toThrow(RoutineNotFound::class);
});
