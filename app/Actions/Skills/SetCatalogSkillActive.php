<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Models\AgentSkill;
use App\Models\User;

/**
 * Turns a catalog skill on or off. Off hides it everywhere but keeps where it was turned on (ADR 0008).
 */
final readonly class SetCatalogSkillActive
{
    public function handle(AgentSkill $skill, bool $active, User $actor): void
    {
        $skill->update(['is_active' => $active, 'updated_by' => $actor->id]);
    }
}
