<?php

declare(strict_types=1);

namespace App\Actions\Versions;

use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Closure;
use Illuminate\Support\Facades\DB;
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
        $saved = false;

        // Work deferred until the save commits (the build's queue push) may still throw after the
        // version is saved: from then on the commit belongs to that version and must stay.
        try {
            return DB::transaction(function () use ($project, $commitMessage, $record, $headBefore, &$saved): mixed {
                DB::afterCommit(function () use (&$saved): void {
                    $saved = true;
                });

                return $record($this->workspace->commit($project, $commitMessage), $headBefore);
            });
        } catch (Throwable $exception) {
            if (! $saved) {
                $this->workspace->resetTo($project, $headBefore);
            }

            throw $exception;
        }
    }
}
