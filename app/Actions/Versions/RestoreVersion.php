<?php

declare(strict_types=1);

namespace App\Actions\Versions;

use App\Enums\VersionSource;
use App\Models\User;
use App\Models\Version;
use App\Services\Workspace\ProjectWorkspace;

/**
 * Brings back the code of an earlier version as a new version; history is never rewritten.
 */
final readonly class RestoreVersion
{
    public function __construct(
        private ProjectWorkspace $workspace,
        private CommitProjectChange $commitChange,
    ) {}

    public function handle(Version $version, User $user): Version
    {
        $project = $version->project()->firstOrFail();

        // Restoring code equal to the current one still records the restore, on the current commit.
        return $this->commitChange->handle(
            $project,
            $user,
            VersionSource::Restore,
            "Restore version {$version->number}",
            "Restaurou a versão {$version->number}",
            fn () => $this->workspace->checkoutTree($project, $version->commit_sha),
            recordUnchanged: true,
        );
    }
}
