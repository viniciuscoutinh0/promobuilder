<?php

declare(strict_types=1);

namespace App\Actions\Apps\Roles;

use App\Data\Apps\AppManifestData;
use App\Data\Apps\AppRoleHolderData;
use App\Data\Apps\AppRoleScopeData;
use App\Enums\AppEnvironment;
use App\Enums\AppRoleRefusal;
use App\Exceptions\Apps\AppForbidden;
use App\Exceptions\Apps\InvalidAppRoleAssignment;
use App\Models\AppRoleAssignment;
use App\Models\Group;
use App\Models\Project;
use App\Models\User;
use App\Queries\Apps\AppRolesQuery;
use App\Rules\CompanyEmail;

/**
 * Gives a role of the app to an email or a group, in one environment. Only the app's admins do it,
 * the app from its own screen or the owner from the project (ADR 0013).
 */
final readonly class AssignAppRole
{
    public function __construct(private AppRolesQuery $roles) {}

    public function handle(Project $project, AppEnvironment $environment, AppManifestData $manifest, User $actor, string $role, AppRoleHolderData $holder, ?AppRoleScopeData $scope = null): AppRoleAssignment
    {
        if (! $this->roles->holds($project, $environment, $manifest, $actor, AppManifestData::ADMIN_ROLE)) {
            throw AppForbidden::notAppAdmin();
        }

        $refusal = match (true) {
            ! $manifest->hasRole($role) => AppRoleRefusal::UndeclaredRole,
            $holder->email !== null && ! CompanyEmail::matches($holder->email) => AppRoleRefusal::OutsideEmail,
            $holder->groupId !== null && ! Group::query()->whereKey($holder->groupId)->exists() => AppRoleRefusal::UnknownGroup,
            default => null,
        };

        if ($refusal !== null) {
            throw InvalidAppRoleAssignment::because($refusal);
        }

        // firstOrCreate falls back to createOrFirst: two admins assigning at once meet at the unique index.
        return $this->roles->assignments($project, $environment)->firstOrCreate(
            ['role' => $role, 'email' => $holder->email, 'group_id' => $holder->groupId, 'scope' => AppRoleScopeData::encode($scope)],
            ['project_id' => $project->id, 'environment' => $environment, 'assigned_by' => $actor->id],
        );
    }
}
