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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Who holds which role of an app in one environment (ADR 0013). Only the roles the served version
 * declares count: the assignments of a dropped role wait for it to come back.
 */
final class AppRolesQuery
{
    /**
     * The roles the person holds, each with the scopes of its assignments (null: the whole table).
     *
     * @return array<string, list<array<string, string>|null>> admin first, then in the order the app declares them
     */
    public function grants(Project $project, AppEnvironment $environment, AppManifestData $manifest, User $user): array
    {
        $scopes = $this->heldBy($this->assignments($project, $environment), $user)
            ->get(['role', 'scope'])
            ->groupBy('role')
            ->map(fn (Collection $assignments): array => $assignments->map(fn (AppRoleAssignment $assignment): ?array => $assignment->scopeValues())->unique()->values()->all());

        if ($user->id === $project->owner_id) {
            $scopes[AppManifestData::ADMIN_ROLE] = [null];
        }

        $grants = [];

        foreach ($this->names($manifest) as $role) {
            if ($scopes->has($role)) {
                $grants[$role] = $scopes->get($role);
            }
        }

        return $grants;
    }

    public function isAdmin(Project $project, AppEnvironment $environment, User $user): bool
    {
        return $user->id === $project->owner_id
            || $this->heldBy($this->assignments($project, $environment), $user)->where('role', AppManifestData::ADMIN_ROLE)->exists();
    }

    /**
     * @return list<array{name: string, description: string, holders: list<array{email: ?string, groupId: ?int, groupName: ?string, scope: ?array<string, string>, owner: bool, canOpen: bool}>}>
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
                    ? [['email' => $owner->email, 'groupId' => null, 'groupName' => null, 'scope' => null, 'owner' => true, 'canOpen' => true]]
                    : []),
                ...$byRole->get($role, collect())->map(fn (AppRoleAssignment $assignment): array => [
                    'email' => $assignment->email,
                    'groupId' => $assignment->group_id,
                    'groupName' => $assignment->group?->name,
                    'scope' => $assignment->scopeValues(),
                    'owner' => false,
                    'canOpen' => $openers($assignment),
                ])->values()->all(),
            ],
        ], $this->names($manifest));
    }

    /**
     * Assignments of roles the served version no longer declares, kept for when they come back.
     *
     * @return Collection<int, AppRoleAssignment>
     */
    public function inactive(Project $project, AppEnvironment $environment, AppManifestData $manifest): Collection
    {
        return $this->assignments($project, $environment)->whereNotIn('role', $this->names($manifest))
            ->with('group:id,name')->orderBy('role')->orderBy('id')->get();
    }

    /**
     * @return HasMany<AppRoleAssignment, Project>
     */
    public function assignments(Project $project, AppEnvironment $environment): HasMany
    {
        return $project->appRoleAssignments()->where('environment', $environment);
    }

    /**
     * @param  HasMany<AppRoleAssignment, Project>  $assignments
     * @return HasMany<AppRoleAssignment, Project>
     */
    private function heldBy(HasMany $assignments, User $user): HasMany
    {
        return $assignments->where(fn (Builder $holder) => $holder
            ->where('email', mb_strtolower($user->email))
            ->orWhereIn('group_id', $user->groups()->select('groups.id')));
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
