<?php

declare(strict_types=1);

use App\Ai\Skills\CatalogSkillPrompt;
use App\Models\AgentSkill;
use App\Models\AgentSkillReference;
use Illuminate\Database\Eloquent\Collection;

it('ranks a loaded catalog skill below the agent rules and lists its references', function (): void {
    $skill = AgentSkill::factory()->create(['name' => 'laws-of-ux', 'body' => '# Laws']);
    AgentSkillReference::factory()->for($skill, 'skill')->create(['path' => 'references/perception.md']);

    expect(app(CatalogSkillPrompt::class)->loaded($skill->load('references')))
        ->toStartWith('[Catalog skill "laws-of-ux"')
        ->toContain("rules in your instructions win if they conflict.]\n\n# Laws")
        ->toEndWith('reference set to its path, when you need it: references/perception.md]');
});

it('puts the tagged skills in one block before the request, and nothing when there are none', function (): void {
    $skill = AgentSkill::factory()->create(['name' => 'tom', 'title' => 'Tom', 'body' => 'Use você.']);

    expect(app(CatalogSkillPrompt::class)->tagged(new Collection([$skill->load('references')])))
        ->toContain("## Skill tom: Tom\n\nUse você.")
        ->toEndWith("[End of the chosen skills. The request follows.]\n\n")
        ->and(app(CatalogSkillPrompt::class)->tagged(new Collection))->toBe('');
});
