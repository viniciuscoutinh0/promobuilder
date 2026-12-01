<?php

declare(strict_types=1);

namespace App\Exceptions\Admin;

use App\Models\User;

final class CannotRemoveOwnAdmin extends AdminException
{
    public static function for(User $user): self
    {
        return new self("User [{$user->id}] tried to remove their own admin role.");
    }
}
