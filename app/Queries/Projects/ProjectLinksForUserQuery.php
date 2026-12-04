<?php

declare(strict_types=1);

namespace App\Queries\Projects;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

final readonly class ProjectLinksForUserQuery
{
    /**
     * @return Collection<int, Project>
     */
    public function handle(User $user): Collection
    {
        return Project::query()
            ->whereHas('members', fn ($members) => $members->where('user_id', $user->id))
            ->latest('updated_at')
            ->latest('id')
            ->get(['id', 'name', 'slug', 'updated_at']);
    }
}
