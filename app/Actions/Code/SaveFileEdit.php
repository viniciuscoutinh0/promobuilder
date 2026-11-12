<?php

declare(strict_types=1);

namespace App\Actions\Code;

use App\Actions\Versions\RecordVersion;
use App\Enums\MessageStatus;
use App\Enums\VersionSource;
use App\Exceptions\Chat\GenerationInProgress;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * A file saved in the code editor: committed as a "manual" version and rebuilt.
 */
final readonly class SaveFileEdit
{
    public function __construct(
        private ProjectWorkspace $workspace,
        private RecordVersion $recordVersion,
    ) {}

    /**
     * @return Version|null Null when the contents did not change.
     */
    public function handle(Project $project, User $user, string $path, string $contents): ?Version
    {
        return DB::transaction(function () use ($project, $user, $path, $contents): ?Version {
            // Same project row lock as SendMessage and RestoreVersion.
            Project::query()->whereKey($project->id)->lockForUpdate()->first(['id']);

            $running = $project->messages()
                ->whereIn('status', [MessageStatus::Pending->value, MessageStatus::Running->value])
                ->exists();

            if ($running) {
                throw GenerationInProgress::for($project);
            }

            try {
                $this->workspace->writeFile($project, $path, $contents);
                $sha = $this->workspace->commit($project, "Manual edit: {$path}");
            } catch (Throwable $exception) {
                // Never leave bytes behind for the next commit to sweep up under another label.
                $this->workspace->discardChanges($project);

                throw $exception;
            }

            if ($sha === null) {
                return null;
            }

            return $this->recordVersion->handle($project, $sha, VersionSource::Manual, "Editou {$path}", $user);
        });
    }
}
