<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Enums\ProjectRole;
use App\Exceptions\Projects\InvalidProjectMember;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;

/**
 * Gives a person a role in the project, or changes the role they already have.
 */
final readonly class ShareProject
{
    public function handle(Project $project, User $user, ProjectRole $role): ProjectMember
    {
        if ($project->owner_id === $user->id) {
            throw InvalidProjectMember::owner();
        }

        if (! in_array($role, ProjectRole::shareable(), true)) {
            throw InvalidProjectMember::role($role);
        }

        return $project->members()->updateOrCreate(['user_id' => $user->id], ['role' => $role]);
    }
}
