<?php

declare(strict_types=1);

namespace App\Queries\Skills;

use App\Data\Skills\SkillMarkdownData;
use App\Enums\ProjectKind;
use App\Models\AgentSkill;
use App\Models\Project;
use App\Models\User;
use App\Services\Skills\PlatformSkills;

/**
 * What the composer's skill picker lists (ADR 0008): the catalog skills the person may tag, marked when
 * already turned on in the project, and the platform skills of the project's kind, shown read-only.
 */
final readonly class SkillPickerQuery
{
    public function __construct(
        private VisibleCatalogSkillsQuery $visible,
        private ProjectSkillsQuery $projectSkills,
        private PlatformSkills $platform,
    ) {}

    /**
     * @return array{catalog: list<array{id: int, title: string, description: string, author: ?string, active: bool}>, platform: list<array{name: string, description: string}>}
     */
    public function handle(User $user, ProjectKind $kind, ?Project $project = null): array
    {
        $active = $project === null ? [] : $this->projectSkills->handle($project)->modelKeys();

        return [
            'catalog' => $this->visible->handle($user)->load('creator:id,name')->map(fn (AgentSkill $skill): array => [
                'id' => $skill->id,
                'title' => $skill->title,
                'description' => $skill->description,
                'author' => $skill->creator?->name,
                'active' => in_array($skill->id, $active, true),
            ])->values()->all(),
            'platform' => array_map(fn (SkillMarkdownData $skill): array => [
                'name' => $skill->name,
                'description' => $skill->description,
            ], $this->platform->forKind($kind)),
        ];
    }
}
