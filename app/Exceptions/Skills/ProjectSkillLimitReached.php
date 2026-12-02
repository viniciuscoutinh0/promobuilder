<?php

declare(strict_types=1);

namespace App\Exceptions\Skills;

use App\Models\Project;

final class ProjectSkillLimitReached extends SkillsException
{
    public static function for(Project $project, int $limit): self
    {
        return new self("Project [{$project->id}] already has {$limit} skills turned on.");
    }
}
