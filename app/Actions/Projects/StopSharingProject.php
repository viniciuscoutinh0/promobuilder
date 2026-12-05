<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\User;

/**
 * The person loses the project. Lists of who opens the published app are the owner's separate
 * choice (UpdateAppAccess) and stay as they are.
 */
final readonly class StopSharingProject
{
    public function handle(Project $project, User $user): void
    {
        $project->members()->where('user_id', $user->id)->delete();
    }
}
