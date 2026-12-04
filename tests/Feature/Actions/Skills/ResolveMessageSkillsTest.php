<?php

declare(strict_types=1);

use App\Actions\Skills\ResolveMessageSkills;
use App\Exceptions\Skills\SkillNotAvailable;
use App\Exceptions\Skills\TooManyMessageSkills;
use App\Models\AgentSkill;
use App\Models\Group;
use App\Models\User;

it('keeps the skills the person may use, once each, in the order picked', function (): void {
    $first = AgentSkill::factory()->create();
    $second = AgentSkill::factory()->create();

    expect(app(ResolveMessageSkills::class)->handle(User::factory()->create(), [$second->id, $first->id, $second->id]))
        ->toBe([$second->id, $first->id]);
});

it('refuses a skill the person cannot use', function (AgentSkill $skill): void {
    expect(fn () => app(ResolveMessageSkills::class)->handle(User::factory()->create(), [$skill->id]))->toThrow(SkillNotAvailable::class);
})->with([
    'inactive' => fn () => AgentSkill::factory()->inactive()->create(),
    'other group' => function () {
        $skill = AgentSkill::factory()->create();
        $skill->groups()->attach(Group::factory()->create());

        return $skill;
    },
    'unknown' => fn () => new AgentSkill(['id' => 999, 'name' => 'nada']),
]);

it('refuses more skills than the limit', function (): void {
    $ids = AgentSkill::factory()->count(ResolveMessageSkills::LIMIT + 1)->create()->pluck('id')->all();

    expect(fn () => app(ResolveMessageSkills::class)->handle(User::factory()->create(), $ids))->toThrow(TooManyMessageSkills::class);
});
