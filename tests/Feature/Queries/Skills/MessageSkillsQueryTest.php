<?php

declare(strict_types=1);

use App\Models\AgentSkill;
use App\Queries\Skills\MessageSkillsQuery;

it('returns the active tagged skills in the order they were picked', function (): void {
    $first = AgentSkill::factory()->create();
    $second = AgentSkill::factory()->create();
    $off = AgentSkill::factory()->inactive()->create();

    expect(app(MessageSkillsQuery::class)->handle([$second->id, $off->id, $first->id, 999])->modelKeys())->toBe([$second->id, $first->id])
        ->and(app(MessageSkillsQuery::class)->handle([]))->toBeEmpty();
});
