<?php

declare(strict_types=1);

namespace App\Actions\Routines;

use App\Exceptions\Routines\RoutineNotFound;
use App\Models\AppRoutine;
use App\Models\Project;
use App\Models\User;

/**
 * Turns on a routine of the published app; it runs as the project owner (ADR 0022).
 */
final readonly class EnableRoutine
{
    /**
     * @throws RoutineNotFound
     */
    public function handle(Project $project, string $name, User $by): AppRoutine
    {
        $routine = $project->publishedVersion()->first()?->routine($name) ?? throw RoutineNotFound::named($name);

        return AppRoutine::query()->updateOrCreate(
            ['project_id' => $project->id, 'name' => $name],
            ['enabled_by' => $by->id, 'next_run_at' => $routine->schedule->nextRunAfter(now()->toImmutable())],
        );
    }
}
