<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ProjectRole;
use App\Models\Project;
use App\Models\User;

final class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        if ($user->is_admin || $user->can_create_projects) {
            return true;
        }

        return $user->groups()->where('can_create_projects', true)->exists();
    }

    public function view(User $user, Project $project): bool
    {
        return $user->is_admin || $this->roleOf($user, $project) instanceof ProjectRole;
    }

    /**
     * Chatting, editing code and restoring versions.
     */
    public function update(User $user, Project $project): bool
    {
        return $this->roleOf($user, $project)?->canEdit() ?? false;
    }

    public function delete(User $user, Project $project): bool
    {
        return $this->roleOf($user, $project) === ProjectRole::Owner;
    }

    /**
     * Asking an admin for a dataset or named query: the owner answers for what the app reads.
     */
    public function requestData(User $user, Project $project): bool
    {
        return $this->roleOf($user, $project) === ProjectRole::Owner;
    }

    private function roleOf(User $user, Project $project): ?ProjectRole
    {
        return $project->members()->where('user_id', $user->id)->first(['role'])?->role;
    }
}
