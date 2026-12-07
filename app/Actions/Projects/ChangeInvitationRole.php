<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Enums\ProjectRole;
use App\Exceptions\Projects\InvalidProjectMember;
use App\Models\ProjectInvitation;

/**
 * The role the invited person gets at their first login. Sends nothing, as a member's role change.
 */
final readonly class ChangeInvitationRole
{
    /**
     * @throws InvalidProjectMember When the role is not one a project is shared as.
     */
    public function handle(ProjectInvitation $invitation, ProjectRole $role): void
    {
        if (! in_array($role, ProjectRole::shareable(), true)) {
            throw InvalidProjectMember::role($role);
        }

        $invitation->update(['role' => $role]);
    }
}
