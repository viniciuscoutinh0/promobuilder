<?php

declare(strict_types=1);

namespace App\Actions\Code;

use App\Actions\Versions\CommitProjectChange;
use App\Enums\VersionSource;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Services\Workspace\ProjectWorkspace;

/**
 * A file saved in the code editor: committed as a "manual" version and rebuilt.
 */
final readonly class SaveFileEdit
{
    public function __construct(
        private ProjectWorkspace $workspace,
        private CommitProjectChange $commitChange,
    ) {}

    /**
     * @return Version|null Null when the contents did not change.
     */
    public function handle(Project $project, User $user, string $path, string $contents): ?Version
    {
        return $this->commitChange->handle(
            $project,
            $user,
            VersionSource::Manual,
            "Manual edit: {$path}",
            "Editou {$path}",
            fn () => $this->workspace->writeFile($project, $path, $contents),
        );
    }
}
