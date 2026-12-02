<?php

declare(strict_types=1);

namespace App\Actions\Versions;

use App\Actions\Chat\EnsureProjectIdle;
use App\Enums\VersionSource;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\DB;

/**
 * Brings back the code of an earlier version as a new version; history is never rewritten.
 */
final readonly class RestoreVersion
{
    public function __construct(
        private ProjectWorkspace $workspace,
        private RecordVersion $recordVersion,
    ) {}

    public function handle(Version $version, User $user): Version
    {
        $project = $version->project()->firstOrFail();

        // Same project row lock as SendMessage: no prompt can start between the check and the commit.
        return DB::transaction(function () use ($project, $version, $user): Version {
            app(EnsureProjectIdle::class)->handle($project);

            $this->workspace->checkoutTree($project, $version->commit_sha);
            $sha = $this->workspace->commit($project, "Restore version {$version->number}")
                ?? $this->workspace->head($project);

            return $this->recordVersion->handle(
                $project,
                $sha,
                VersionSource::Restore,
                "Restaurou a versão {$version->number}",
                $user,
            );
        });
    }
}
