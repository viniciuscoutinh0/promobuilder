<?php

declare(strict_types=1);

namespace App\Actions\Versions;

use App\Actions\Chat\EnsureProjectIdle;
use App\Enums\VersionSource;
use App\Exceptions\Chat\GenerationInProgress;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Services\Workspace\ProjectWorkspace;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * A change to a project's code made by a person (an edit, a visual edit, a restore): under the
 * project row lock, only while the agent is idle, committed as one new version or not at all.
 */
final readonly class CommitProjectChange
{
    public function __construct(
        private EnsureProjectIdle $ensureIdle,
        private ProjectWorkspace $workspace,
        private RecordVersion $recordVersion,
        private CommitAndRecord $commitAndRecord,
    ) {}

    /**
     * @param  Closure(): void  $change  Writes the workspace; runs under the lock, after the idle check.
     * @param  bool  $recordUnchanged  Record a version on the current commit even when no file changed.
     * @param  int|null  $messageId  The chat message the change came from (an approved spec draft).
     * @return Version|null Null when the change left every file as it was.
     *
     * @throws GenerationInProgress
     */
    public function handle(
        Project $project,
        User $user,
        VersionSource $source,
        string $commitMessage,
        string $summary,
        Closure $change,
        bool $recordUnchanged = false,
        ?int $messageId = null,
    ): ?Version {
        // Set under the lock, once the project is idle: before that the head may still move.
        $headBefore = null;
        $saved = false;

        try {
            return DB::transaction(function () use ($project, $user, $source, $commitMessage, $summary, $change, $recordUnchanged, $messageId, &$headBefore, &$saved): ?Version {
                $this->ensureIdle->handle($project);
                $headBefore = $this->workspace->head($project);
                DB::afterCommit(function () use (&$saved): void {
                    $saved = true;
                });
                // Never commit bytes nobody committed, such as a stopped run's half edits.
                $this->workspace->discardChanges($project);

                try {
                    $change();
                } catch (Throwable $exception) {
                    // Never leave bytes behind for the next commit to sweep up under another label.
                    $this->workspace->discardChanges($project);

                    throw $exception;
                }

                return $this->commitAndRecord->handle($project, $commitMessage, function (?string $sha, string $headBefore) use ($project, $user, $source, $summary, $recordUnchanged, $messageId): ?Version {
                    if ($sha === null && ! $recordUnchanged) {
                        return null;
                    }

                    return $this->recordVersion->handle($project, $sha ?? $headBefore, $source, $summary, $user, $messageId);
                });
            });
        } catch (Throwable $exception) {
            // CommitAndRecord runs as a savepoint here: when this transaction's own COMMIT fails,
            // its version is gone but its git commit stays, for the next save to ship.
            if ($headBefore !== null && ! $saved) {
                $this->workspace->resetTo($project, $headBefore);
            }

            throw $exception;
        }
    }
}
