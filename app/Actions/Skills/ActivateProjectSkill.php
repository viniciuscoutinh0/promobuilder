<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Actions\Projects\LockProject;
use App\Exceptions\Skills\ProjectSkillLimitReached;
use App\Exceptions\Skills\SkillNotAvailable;
use App\Models\AgentSkill;
use App\Models\Project;
use App\Models\User;
use App\Queries\Skills\ProjectSkillsQuery;
use App\Queries\Skills\VisibleCatalogSkillsQuery;
use Illuminate\Support\Facades\DB;

/**
 * Turns a catalog skill on in a project. Who may use it is checked here, once: after that it serves
 * every member of the project (ADR 0008).
 */
final readonly class ActivateProjectSkill
{
    public const int LIMIT = 10;

    public function __construct(
        private VisibleCatalogSkillsQuery $visible,
        private ProjectSkillsQuery $active,
        private LockProject $lockProject,
    ) {}

    public function handle(Project $project, AgentSkill $skill, User $actor): void
    {
        if (! $this->visible->handle($actor)->contains($skill)) {
            throw SkillNotAvailable::for($skill, $actor);
        }

        DB::transaction(function () use ($project, $skill, $actor): void {
            // Two editors cannot both pass the limit.
            $this->lockProject->handle($project);
            $active = $this->active->handle($project);

            if ($active->contains($skill)) {
                return;
            }

            if ($active->count() >= self::LIMIT) {
                throw ProjectSkillLimitReached::for($project, self::LIMIT);
            }

            $project->agentSkills()->syncWithoutDetaching([$skill->id => ['activated_by' => $actor->id]]);
        });
    }
}
