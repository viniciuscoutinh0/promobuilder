<?php

declare(strict_types=1);

use App\Models\AgentSkill;
use App\Models\User;

it('lets only admins manage catalog skills', function (string $ability, bool $withModel): void {
    $skill = AgentSkill::factory()->create();
    $arguments = $withModel ? $skill : AgentSkill::class;

    expect(User::factory()->admin()->create()->can($ability, $arguments))->toBeTrue()
        ->and(User::factory()->create()->can($ability, $arguments))->toBeFalse();
})->with([
    'viewAny' => ['viewAny', false],
    'create' => ['create', false],
    'update' => ['update', true],
    'delete' => ['delete', true],
]);
