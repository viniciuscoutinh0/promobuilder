<?php

declare(strict_types=1);

use App\Actions\Skills\DeleteCatalogSkill;
use App\Exceptions\Skills\CatalogSkillStillActive;
use App\Models\AgentSkill;
use App\Models\AgentSkillReference;

it('deletes an inactive skill with its references', function (): void {
    $skill = AgentSkill::factory()->inactive()->create();
    AgentSkillReference::factory()->for($skill, 'skill')->create();

    app(DeleteCatalogSkill::class)->handle($skill);

    expect(AgentSkill::query()->count())->toBe(0)
        ->and(AgentSkillReference::query()->count())->toBe(0);
});

it('refuses to delete an active skill', function (): void {
    $skill = AgentSkill::factory()->create();

    expect(fn () => app(DeleteCatalogSkill::class)->handle($skill))->toThrow(CatalogSkillStillActive::class);
    expect($skill->fresh())->not->toBeNull();
});
