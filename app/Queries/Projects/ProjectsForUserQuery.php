<?php

declare(strict_types=1);

namespace App\Queries\Projects;

use App\Enums\ProjectScope;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

final readonly class ProjectsForUserQuery
{
    /**
     * The person's projects, most recently changed first, filtered by name and by who owns them.
     *
     * @return Collection<int, Project>
     */
    public function handle(User $user, string $search = '', ProjectScope $scope = ProjectScope::All): Collection
    {
        $search = trim($search);

        return Project::query()
            ->whereHas('members', fn ($members) => $members->where('user_id', $user->id))
            ->when($scope === ProjectScope::Mine, fn ($query) => $query->where('owner_id', $user->id))
            ->when($scope === ProjectScope::Shared, fn ($query) => $query->where('owner_id', '!=', $user->id))
            // Lowercase both sides: the same matching on SQLite and SQL Server (.ai/rules/database.md).
            ->when($search !== '', fn ($query) => $query->whereRaw('lower(name) like ?', ['%'.Str::lower($search).'%']))
            ->with(['currentVersion', 'owner'])
            ->latest('updated_at')
            ->latest('id')
            ->get();
    }
}
