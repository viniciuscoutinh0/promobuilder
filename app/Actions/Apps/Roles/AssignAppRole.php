<?php

declare(strict_types=1);

namespace App\Actions\Apps\Roles;

use App\Data\Apps\AppManifestData;
use App\Data\Apps\AppRoleHolderData;
use App\Data\Apps\AppRoleScopeData;
use App\Enums\AppEnvironment;
use App\Exceptions\Apps\AppForbidden;
use App\Models\AppRoleAssignment;
use App\Models\Group;
use App\Models\Project;
use App\Models\User;
use App\Queries\Apps\AppRolesQuery;
use App\Rules\CompanyEmail;
use Illuminate\Validation\ValidationException;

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

        if (! $manifest->hasRole($role)) {
            throw ValidationException::withMessages(['role' => "The app does not declare the role \"{$role}\": add it under \"roles\" in app.config.json and build again."]);
        }

        if ($holder->email !== null && ! CompanyEmail::matches($holder->email)) {
            throw ValidationException::withMessages(['email' => 'Roles go only to emails of '.implode(', ', CompanyEmail::domains()).'.']);
        }

        if ($holder->groupId !== null && ! Group::query()->whereKey($holder->groupId)->exists()) {
            throw ValidationException::withMessages(['groupId' => "There is no group {$holder->groupId}."]);
        }

        // firstOrCreate falls back to createOrFirst: two admins assigning at once meet at the unique index.
        return $this->roles->assignments($project, $environment)->firstOrCreate(
            ['role' => $role, 'email' => $holder->email, 'group_id' => $holder->groupId, 'scope' => AppRoleScopeData::encode($scope)],
            ['project_id' => $project->id, 'environment' => $environment, 'assigned_by' => $actor->id],
        );
    }
}
