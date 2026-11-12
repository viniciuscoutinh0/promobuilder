<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Exceptions\Admin\ActorIsNotAdmin;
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

        DB::transaction(function () use ($user, $actor, $isAdmin, $canCreateProjects, $dailyTokenLimit, $groupIds): void {
            // Lock both rows and re-read the actor: two admins demoting each other at the same time
            // must not leave the platform without admins (the actor always stays one).
            $rows = User::query()->whereKey([$user->id, $actor->id])->lockForUpdate()->get(['id', 'is_admin']);

            if (! (bool) $rows->firstWhere('id', $actor->id)?->is_admin) {
                throw ActorIsNotAdmin::for($actor);
            }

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
