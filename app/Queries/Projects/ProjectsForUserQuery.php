<?php

declare(strict_types=1);

namespace App\Queries\Projects;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

final readonly class ProjectsForUserQuery
{
    /**
     * @return Collection<int, Project>
     */
    /**
     * @param  'all'|'mine'|'shared'  $scope  every project of the person, the ones they own, or the ones shared with them
     */
    public function handle(User $user, string $search = '', string $scope = 'all'): Collection
    {
        return Project::query()
            ->whereHas('members', fn ($members) => $members->where('user_id', $user->id))
            ->when($scope === 'mine', fn ($query) => $query->where('owner_id', $user->id))
            ->when($scope === 'shared', fn ($query) => $query->where('owner_id', '!=', $user->id))
            ->when(trim($search) !== '', fn ($query) => $query->whereLike('name', '%'.trim($search).'%'))
            ->with(['currentVersion', 'owner'])
            ->latest('updated_at')
            ->latest('id')
            ->get();
    }
}
