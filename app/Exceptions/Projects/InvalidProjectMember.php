<?php

declare(strict_types=1);

namespace App\Exceptions\Projects;

use App\Enums\ProjectRole;

/**
 * The owner is only projects.owner_id: never a member row, and no member gets the owner's role.
 */
final class InvalidProjectMember extends ProjectException
{
    public static function owner(): self
    {
        return new self('The owner already has the project; members are the people it is shared with.');
    }

    public static function role(ProjectRole $role): self
    {
        return new self("A project is shared as editor or viewer, not as {$role->value}.");
    }
}
