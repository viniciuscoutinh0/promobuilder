<?php

declare(strict_types=1);

namespace App\Queries\Skills;

use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Models\Project;

/**
 * The skills tagged on the last request a person typed in a project: what a follow-up request
 * (a fix, interview answers, building the spec) keeps following (ADR 0008).
 */
final readonly class LatestRequestSkillsQuery
{
    /**
     * @return list<int>
     */
    public function handle(Project $project): array
    {
        $skills = $project->messages()
            ->where('role', MessageRole::User->value)
            ->where('kind', MessageKind::Prompt->value)
            ->latest('id')
            ->value('skills');

        $skills = is_string($skills) ? json_decode($skills, true) : $skills;

        return is_array($skills) ? array_values(array_map(intval(...), $skills)) : [];
    }
}
