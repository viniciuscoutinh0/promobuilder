<?php

declare(strict_types=1);

namespace App\Actions\Versions;

use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Closure;
use Throwable;

/**
 * Commits the workspace and records what the commit is (its version) as one step: if recording
 * throws, git goes back to the head before the commit, so no commit stays in the project without
 * its version for the next save to ship under another label.
 */
final readonly class CommitAndRecord
{
    public function __construct(private ProjectWorkspace $workspace) {}

    /**
     * @template TResult
     *
     * @param  Closure(?string, string): TResult  $record  Gets the new commit (null when no file changed) and the head before it.
     * @return TResult
     */
    public function handle(Project $project, string $commitMessage, Closure $record): mixed
    {
        $headBefore = $this->workspace->head($project);

        try {
            return $record($this->workspace->commit($project, $commitMessage), $headBefore);
        } catch (Throwable $exception) {
            $this->workspace->resetTo($project, $headBefore);

            throw $exception;
        }
    }
}
