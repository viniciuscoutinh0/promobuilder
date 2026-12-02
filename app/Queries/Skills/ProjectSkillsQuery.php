<?php

declare(strict_types=1);

namespace App\Queries\Skills;

use App\Models\AgentSkill;
use App\Models\Project;
use Illuminate\Database\Eloquent\Collection;

/**
 * Catalog skills turned on in a project and still active in the catalog: the ones the agent sees.
 */
final readonly class ProjectSkillsQuery
{
    /**
     * @return Collection<int, AgentSkill>
     */
    public function handle(Project $project): Collection
    {
        return $project->agentSkills()
            ->where('agent_skills.is_active', true)
            ->with('references:id,agent_skill_id,path')
            ->orderBy('agent_skills.name')
            ->get();
    }
}
