<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Actions\Projects\LockProject;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Exceptions\Chat\GenerationInProgress;
use App\Models\Message;
use App\Models\Project;
use App\Services\Chat\CancellationSignal;

/**
 * Locks the project row and refuses while the agent works on it, a stopped run included until it
 * has noticed the stop and discarded its edits. Call it inside the transaction of a change to the
 * project: two changes cannot both pass the check.
 */
final readonly class EnsureProjectIdle
{
    public function __construct(private LockProject $lockProject, private CancellationSignal $cancellation) {}

    /**
     * @throws GenerationInProgress
     */
    public function handle(Project $project): void
    {
        $this->lockProject->handle($project);

        if ($project->messages()->whereIn('status', MessageStatus::activeValues())->exists()) {
            throw GenerationInProgress::for($project);
        }

        $lastAnswer = $project->messages()->where('role', MessageRole::Assistant->value)->latest('id')->first(['id']);

        if ($lastAnswer instanceof Message && $this->cancellation->raised($lastAnswer)) {
            throw GenerationInProgress::for($project);
        }
    }
}
