<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Takes the published app offline. The data of the production environment stays.
 */
final readonly class UnpublishApp
{
    public function handle(Project $project, User $user): void
    {
        if ($project->refresh()->published_version_id === null) {
            return;
        }

        DB::transaction(function () use ($project, $user): void {
            $project->update(['published_version_id' => null]);

            $project->deployments()->create(['version_id' => null, 'published_by' => $user->id]);
        });
    }
}
