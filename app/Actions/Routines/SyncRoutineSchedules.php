<?php

declare(strict_types=1);

namespace App\Actions\Routines;

use App\Models\AppRoutine;
use App\Models\Project;

/**
 * After a publish, rollback or unpublish: each routine turned on runs on the schedule of the
 * published version, and waits (no next run) while that version does not have it (ADR 0022).
 */
final readonly class SyncRoutineSchedules
{
    public function handle(Project $project): void
    {
        $version = $project->publishedVersion()->first();
        $now = now()->toImmutable();

        foreach (AppRoutine::query()->where('project_id', $project->id)->get() as $enabled) {
            $enabled->update(['next_run_at' => $version?->routine($enabled->name)?->schedule->nextRunAfter($now)]);
        }
    }
}
