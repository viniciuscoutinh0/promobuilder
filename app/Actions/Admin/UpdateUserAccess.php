<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Exceptions\Admin\CannotRemoveOwnAdmin;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final readonly class UpdateUserAccess
{
    /**
     * @param  list<int>  $groupIds
     */
    public function handle(User $user, User $actor, bool $isAdmin, bool $canCreateProjects, ?int $dailyTokenLimit, array $groupIds): User
    {
        if ($user->is($actor) && $user->is_admin && ! $isAdmin) {
            throw CannotRemoveOwnAdmin::for($user);
        }

        DB::transaction(function () use ($user, $isAdmin, $canCreateProjects, $dailyTokenLimit, $groupIds): void {
            $user->update([
                'is_admin' => $isAdmin,
                'can_create_projects' => $canCreateProjects,
                'daily_token_limit' => $dailyTokenLimit,
            ]);

            $user->groups()->sync($groupIds);
        });

        return $user;
    }
}
