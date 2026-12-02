<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Exceptions\Skills\CatalogSkillStillActive;
use App\Models\AgentSkill;

/**
 * Deletes a catalog skill. Only an inactive one, so nothing in use disappears by one click (ADR 0008).
 */
final readonly class DeleteCatalogSkill
{
    public function handle(AgentSkill $skill): void
    {
        if ($skill->is_active) {
            throw CatalogSkillStillActive::for($skill);
        }

        $skill->delete();
    }
}
