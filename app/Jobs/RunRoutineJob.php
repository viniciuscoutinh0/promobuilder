<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Routines\NotifyRoutineFailure;
use App\Actions\Routines\RunRoutine;
use App\Enums\AppEnvironment;
use App\Enums\RoutineRunStatus;
use App\Enums\RoutineTrigger;
use App\Exceptions\Routines\RoutineNotFound;
use App\Models\Project;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * A scheduled run of a routine on the published app, as the project owner (ADR 0022). Not
 * retried: a run that wrote rows before failing would write them again.
 */
final class RunRoutineJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public int $projectId, public string $name) {}

    public function handle(RunRoutine $run, NotifyRoutineFailure $notify): void
    {
        $project = Project::query()->with('owner')->find($this->projectId);
        if ($project === null) {
            return;
        }

        try {
            $result = $run->handle($project, $this->name, AppEnvironment::Production, $project->owner, RoutineTrigger::Schedule);
        } catch (RoutineNotFound) {
            // Unpublished or removed since it was queued.
            return;
        }

        if ($result->status === RoutineRunStatus::Failed) {
            $notify->handle($result);
        }
    }
}
