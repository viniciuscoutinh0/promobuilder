<?php

declare(strict_types=1);

namespace App\Actions\Routines;

use App\Models\AppRoutine;
use App\Models\Project;

/**
 * After a publish, rollback or unpublish: each routine turned on runs on the schedule of the
 * published version, and waits (no next run) while that version does not have it (ADR 0022).
 * A run already due keeps its turn.
 */
final readonly class SyncRoutineSchedules
{
    public function handle(Project $project): void
    {
        $now = now()->toImmutable();

        foreach (AppRoutine::query()->where('project_id', $project->id)->get() as $enabled) {
            $routine = $project->publishedRoutine($enabled->name);
            // A run already due and not yet started keeps its turn: the scheduler takes it next.
            $due = $enabled->next_run_at !== null && ! $enabled->next_run_at->isFuture();

            $enabled->update(['next_run_at' => $routine === null ? null : ($due ? $enabled->next_run_at : $routine->schedule->nextRunAfter($now))]);
        }
    }
}
