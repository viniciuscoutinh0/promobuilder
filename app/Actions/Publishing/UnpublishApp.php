<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Models\Deployment;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Takes the published app offline. The data of the production environment stays.
 */
final readonly class UnpublishApp
{
    public function handle(Project $project, User $user): ?Deployment
    {
        if ($project->refresh()->published_version_id === null) {
            return null;
        }

        return DB::transaction(function () use ($project, $user): Deployment {
            $project->update(['published_version_id' => null]);

            return $project->deployments()->create(['version_id' => null, 'published_by' => $user->id]);
        });
    }
}
