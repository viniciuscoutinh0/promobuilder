<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Models\Project;

/**
 * Takes the project row lock until the surrounding transaction ends, so two changes of the same
 * project (a publish and a rollback, say) run one after the other. Call it inside DB::transaction().
 */
final readonly class LockProject
{
    /**
     * @return Project The row as it is now, read under the lock: the caller's model may be stale.
     */
    public function handle(Project $project): Project
    {
        return Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
    }
}
