<?php

declare(strict_types=1);

namespace App\Actions\Apps\Roles;

use App\Data\Apps\AppManifestData;
use App\Data\Apps\AppRoleHolderData;
use App\Data\Apps\AppRoleScopeData;
use App\Enums\AppEnvironment;
use App\Exceptions\Apps\AppForbidden;
use App\Models\Project;
use App\Models\User;
use App\Queries\Apps\AppRolesQuery;

/**
 * Takes a role of the app back from an email or a group. The owner's admin role is not an
 * assignment, so it cannot be taken (ADR 0013).
 */
final readonly class RevokeAppRole
{
    public function __construct(private AppRolesQuery $roles) {}

    public function handle(Project $project, AppEnvironment $environment, AppManifestData $manifest, User $actor, string $role, AppRoleHolderData $holder, ?AppRoleScopeData $scope = null): void
    {
        if (! $this->roles->holds($project, $environment, $manifest, $actor, AppManifestData::ADMIN_ROLE)) {
            throw AppForbidden::notAppAdmin();
        }

        $this->roles->assignments($project, $environment)
            ->where(['role' => $role, 'email' => $holder->email, 'group_id' => $holder->groupId, 'scope' => AppRoleScopeData::encode($scope)])
            ->delete();
    }
}
