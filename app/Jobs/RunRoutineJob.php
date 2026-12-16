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
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * A run of a routine (ADR 0022): scheduled on the published app as the project owner, or asked
 * for in Mais → Rotinas on the preview as whoever asked. On its own queue, so it never waits
 * behind an agent's answer. Not retried: a run that wrote rows before failing would write them
 * again.
 */
final class RunRoutineJob implements ShouldQueue
{
    use Queueable;

    public const string QUEUE = 'routines';

    public int $tries = 1;

    /** Under the export worker's --timeout (compose.yaml), which serves this queue. */
    public int $timeout = 140;

    public function __construct(
        public int $projectId,
        public string $name,
        public AppEnvironment $environment = AppEnvironment::Production,
        /** Who asked, for a preview run; production runs as the project owner. */
        public ?int $userId = null,
    ) {
        $this->onQueue(self::QUEUE);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [];
    }

    public function handle(RunRoutine $run, NotifyRoutineFailure $notify): void
    {
        $project = Project::query()->with('owner')->find($this->projectId);
        $scheduled = $this->environment === AppEnvironment::Production;
        $user = $scheduled ? $project?->owner : User::query()->find($this->userId);

        // Gone, or a scheduled routine turned off since it was queued.
        if ($project === null || $user === null || ($scheduled && ! $project->appRoutines()->where('name', $this->name)->exists())) {
            return;
        }

        try {
            $result = $run->handle($project, $this->name, $this->environment, $user, $scheduled ? RoutineTrigger::Schedule : RoutineTrigger::Manual);
        } catch (RoutineNotFound) {
            // The served version lost it since it was queued.
            return;
        }

        // Whoever runs it on the preview sees the result on the screen.
        if ($scheduled && $result->status === RoutineRunStatus::Failed) {
            $notify->handle($result);
        }
    }
}
