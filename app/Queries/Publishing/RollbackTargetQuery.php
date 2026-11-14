<?php

declare(strict_types=1);

namespace App\Queries\Publishing;

use App\Enums\BuildStatus;
use App\Models\Project;
use App\Models\Version;

/**
 * The version a rollback goes to: the newest version below the one in production that was
 * published at some point and still has a build. Repeated rollbacks keep stepping back.
 */
final readonly class RollbackTargetQuery
{
    public function handle(Project $project): ?Version
    {
        // Read from the database: the caller's model may predate the last publish.
        $publishedId = Project::query()->whereKey($project->id)->value('published_version_id');
        $current = $publishedId === null ? null : $project->versions()->whereKey($publishedId)->value('number');

        if ($current === null) {
            return null;
        }

        return $project->versions()
            ->where('number', '<', $current)
            ->where('build_status', BuildStatus::Succeeded->value)
            ->whereIn('id', $project->deployments()->whereNotNull('version_id')->select('version_id'))
            ->orderByDesc('number')
            ->first();
    }
}
