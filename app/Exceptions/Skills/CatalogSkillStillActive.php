<?php

declare(strict_types=1);

namespace App\Exceptions\Skills;

use App\Models\AgentSkill;

final class CatalogSkillStillActive extends SkillsException
{
    public static function for(AgentSkill $skill): self
    {
        return new self("Catalog skill [{$skill->name}] must be turned off before it is deleted.");
    }
}
