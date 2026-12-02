<?php

declare(strict_types=1);

use App\Models\AgentSkill;
use App\Models\Group;
use App\Models\User;
use App\Queries\Skills\VisibleCatalogSkillsQuery;

it('shows active skills open to everyone or to one of the person\'s groups, by title', function (): void {
    $marketing = Group::factory()->create();
    $finance = Group::factory()->create();
    $person = User::factory()->create();
    $person->groups()->attach($marketing);

    AgentSkill::factory()->create(['title' => 'Tom de voz']);
    AgentSkill::factory()->create(['title' => 'Campanhas'])->groups()->attach($marketing);
    AgentSkill::factory()->create(['title' => 'Fechamento'])->groups()->attach($finance);
    AgentSkill::factory()->inactive()->create(['title' => 'Antiga']);

    expect(app(VisibleCatalogSkillsQuery::class)->handle($person)->pluck('title')->all())->toBe(['Campanhas', 'Tom de voz']);
});

it('shows every active skill to an admin', function (): void {
    AgentSkill::factory()->create(['title' => 'Tom de voz']);
    AgentSkill::factory()->create(['title' => 'Fechamento'])->groups()->attach(Group::factory()->create());
    AgentSkill::factory()->inactive()->create();

    expect(app(VisibleCatalogSkillsQuery::class)->handle(User::factory()->admin()->create())->pluck('title')->all())
        ->toBe(['Fechamento', 'Tom de voz']);
});
