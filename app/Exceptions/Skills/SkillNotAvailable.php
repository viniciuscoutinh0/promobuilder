<?php

declare(strict_types=1);

namespace App\Exceptions\Skills;

use App\Models\AgentSkill;
use App\Models\User;

/**
 * The skill is turned off in the catalog, or limited to groups the person is not in.
 */
final class SkillNotAvailable extends SkillsException
{
    public static function for(AgentSkill $skill, User $user): self
    {
        return new self("Catalog skill [{$skill->name}] is not available to user [{$user->id}].");
    }

    public static function id(int $id, User $user): self
    {
        return new self("Catalog skill [{$id}] is not available to user [{$user->id}].");
    }

    /**
     * What people see, in pt-BR.
     */
    public function notice(): string
    {
        return 'Essa habilidade não está disponível para você.';
    }
}
