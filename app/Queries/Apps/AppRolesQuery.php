<?php

declare(strict_types=1);

namespace App\Queries\Apps;

use App\Data\Apps\AppManifestData;
use App\Enums\AppAccess;
use App\Enums\AppEnvironment;
use App\Models\AppRoleAssignment;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who holds which role of an app in one environment (ADR 0013). Only the roles the served version
 * declares count: the assignments of a dropped role wait for it to come back.
 */
final class AppRolesQuery
{
    /**
     * @return list<string> the roles the person holds, admin first, then in the order the app declares them
     */
    public function held(Project $project, AppEnvironment $environment, AppManifestData $manifest, User $user): array
    {
        $assigned = $this->assignments($project, $environment)
            ->where(fn (Builder $holder) => $holder
                ->where('email', mb_strtolower($user->email))
                ->orWhereIn('group_id', $user->groups()->select('groups.id')))
            ->pluck('role')
            ->all();

        if ($user->id === $project->owner_id) {
            $assigned[] = AppManifestData::ADMIN_ROLE;
        }

        return array_values(array_filter(
            $this->names($manifest),
            fn (string $role): bool => in_array($role, $assigned, true),
        ));
    }

    public function holds(Project $project, AppEnvironment $environment, AppManifestData $manifest, User $user, string $role): bool
    {
        return in_array($role, $this->held($project, $environment, $manifest, $user), true);
    }

    /**
     * @return list<array{name: string, description: string, holders: list<array{email: ?string, groupId: ?int, groupName: ?string, owner: bool, canOpen: bool}>}>
     */
    public function holders(Project $project, AppEnvironment $environment, AppManifestData $manifest): array
    {
        /** @var Collection<string, Collection<int, AppRoleAssignment>> $byRole */
        $assignments = $this->assignments($project, $environment)->with('group:id,name')->orderBy('id')->get();
        $byRole = $assignments->groupBy('role');
        $descriptions = [AppManifestData::ADMIN_ROLE => 'Atribui os papéis do app.', ...$manifest->roles()];
        $owner = $project->owner;
        $openers = $this->openers($project, $environment, $assignments);

        return array_map(fn (string $role): array => [
            'name' => $role,
            'description' => $descriptions[$role],
            'holders' => [
                ...($role === AppManifestData::ADMIN_ROLE
                    ? [['email' => $owner->email, 'groupId' => null, 'groupName' => null, 'owner' => true, 'canOpen' => true]]
                    : []),
                ...$byRole->get($role, collect())->map(fn (AppRoleAssignment $assignment): array => [
                    'email' => $assignment->email,
                    'groupId' => $assignment->group_id,
                    'groupName' => $assignment->group?->name,
                    'owner' => false,
                    'canOpen' => $openers($assignment),
                ])->values()->all(),
            ],
        ], $this->names($manifest));
    }

    /**
     * @return Builder<AppRoleAssignment>
     */
    public function assignments(Project $project, AppEnvironment $environment): Builder
    {
        return AppRoleAssignment::query()->whereBelongsTo($project)->where('environment', $environment);
    }

    /**
     * @return list<string>
     */
    private function names(AppManifestData $manifest): array
    {
        return [AppManifestData::ADMIN_ROLE, ...array_keys($manifest->roles())];
    }

    /**
     * Whether each holder may open the app at all: a role never grants that by itself. Loads the
     * people and the app's groups once for the whole list.
     *
     * @param  Collection<int, AppRoleAssignment>  $assignments
     * @return \Closure(AppRoleAssignment): bool
     */
    private function openers(Project $project, AppEnvironment $environment, Collection $assignments): \Closure
    {
        $production = $environment === AppEnvironment::Production;
        $everyone = $production && $project->app_access === AppAccess::Company;
        $appGroups = $production ? $project->appGroups()->pluck('groups.id')->map(fn (mixed $id): int => (int) $id)->all() : [];
        $users = User::query()->whereIn('email', $assignments->pluck('email')->filter()->all())->get()
            ->keyBy(fn (User $user): string => mb_strtolower($user->email));

        return function (AppRoleAssignment $assignment) use ($project, $environment, $everyone, $appGroups, $users): bool {
            if ($assignment->group_id !== null) {
                return $everyone || in_array((int) $assignment->group_id, $appGroups, true);
            }

            $user = $users->get((string) $assignment->email);

            return $user === null ? $everyone : $user->can($environment->host()->ability(), $project);
        };
    }
}
