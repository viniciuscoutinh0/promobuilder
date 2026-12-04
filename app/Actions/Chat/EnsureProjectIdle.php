<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Actions\Projects\LockProject;
use App\Enums\MessageStatus;
use App\Exceptions\Chat\GenerationInProgress;
use App\Models\Project;

/**
 * Locks the project row and refuses while the agent works on it. Call it inside the transaction of
 * a change to the project: two changes cannot both pass the check (sending, saving, restoring, approving).
 */
final readonly class EnsureProjectIdle
{
    public function __construct(private LockProject $lockProject) {}

    /**
     * @throws GenerationInProgress
     */
    public function handle(Project $project): void
    {
        $this->lockProject->handle($project);

        if ($project->messages()->whereIn('status', MessageStatus::activeValues())->exists()) {
            throw GenerationInProgress::for($project);
        }
    }
}
