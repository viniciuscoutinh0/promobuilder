<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Models\AgentSkill;
use App\Models\Project;

final readonly class DeactivateProjectSkill
{
    public function handle(Project $project, AgentSkill $skill): void
    {
        $project->agentSkills()->detach($skill->id);
    }
}
