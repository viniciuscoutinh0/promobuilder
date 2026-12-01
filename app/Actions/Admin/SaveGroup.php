<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Models\Group;
use Illuminate\Support\Facades\DB;

final readonly class SaveGroup
{
    /**
     * @param  list<int>  $userIds
     */
    public function handle(?Group $group, string $name, bool $canCreateProjects, array $userIds): Group
    {
        return DB::transaction(function () use ($group, $name, $canCreateProjects, $userIds): Group {
            $group ??= new Group;
            $group->fill(['name' => $name, 'can_create_projects' => $canCreateProjects])->save();
            $group->users()->sync($userIds);

            return $group;
        });
    }
}
