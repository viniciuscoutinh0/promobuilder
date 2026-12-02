<?php

declare(strict_types=1);

use App\Actions\Skills\SaveCatalogSkill;
use App\Data\Skills\CatalogSkillData;
use App\Data\Skills\SkillReferenceData;
use App\Models\AgentSkill;
use App\Models\Group;
use App\Models\User;

function catalogSkillData(array $overrides = []): CatalogSkillData
{
    return new CatalogSkillData(...$overrides + [
        'name' => 'tom-de-voz',
        'title' => 'Tom de voz',
        'description' => 'Escreva no tom da marca.',
        'body' => '# Tom de voz',
        'references' => [new SkillReferenceData('references/exemplos.md', 'Olá!')],
        'groupIds' => [],
        'isActive' => true,
    ]);
}

it('creates a catalog skill with its references and groups, recording who wrote it', function (): void {
    $admin = User::factory()->admin()->create();
    $group = Group::factory()->create();

    $skill = app(SaveCatalogSkill::class)->handle(null, catalogSkillData(['groupIds' => [$group->id]]), $admin);

    expect($skill->only(['name', 'title', 'description', 'body', 'is_active', 'created_by', 'updated_by']))->toBe([
        'name' => 'tom-de-voz',
        'title' => 'Tom de voz',
        'description' => 'Escreva no tom da marca.',
        'body' => '# Tom de voz',
        'is_active' => true,
        'created_by' => $admin->id,
        'updated_by' => $admin->id,
    ])
        ->and($skill->references()->pluck('content', 'path')->all())->toBe(['references/exemplos.md' => 'Olá!'])
        ->and($skill->groups()->pluck('groups.id')->all())->toBe([$group->id]);
});

it('replaces references and groups on update and keeps the original author', function (): void {
    $author = User::factory()->admin()->create();
    $editor = User::factory()->admin()->create();
    $skill = AgentSkill::factory()->create(['created_by' => $author->id]);
    $skill->references()->create(['path' => 'references/velha.md', 'content' => 'x']);
    $skill->groups()->attach(Group::factory()->create());

    app(SaveCatalogSkill::class)->handle($skill, catalogSkillData([
        'references' => [new SkillReferenceData('references/nova.md', 'y')],
        'isActive' => false,
    ]), $editor);

    $skill->refresh();

    expect($skill->name)->toBe('tom-de-voz')
        ->and($skill->is_active)->toBeFalse()
        ->and($skill->created_by)->toBe($author->id)
        ->and($skill->updated_by)->toBe($editor->id)
        ->and($skill->references()->pluck('path')->all())->toBe(['references/nova.md'])
        ->and($skill->groups()->count())->toBe(0);
});
