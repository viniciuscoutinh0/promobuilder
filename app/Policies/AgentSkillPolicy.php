<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AgentSkill;
use App\Models\User;

/**
 * Catalog skills are curated by admins only (ADR 0008).
 */
final class AgentSkillPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_admin;
    }

    public function create(User $user): bool
    {
        return $user->is_admin;
    }

    public function update(User $user, AgentSkill $skill): bool
    {
        return $user->is_admin;
    }

    public function delete(User $user, AgentSkill $skill): bool
    {
        return $user->is_admin;
    }
}
