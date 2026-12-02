<?php

declare(strict_types=1);

use App\Actions\Skills\SetCatalogSkillActive;
use App\Models\AgentSkill;
use App\Models\User;

it('turns a skill off and on, recording who changed it', function (): void {
    $admin = User::factory()->admin()->create();
    $skill = AgentSkill::factory()->create();

    app(SetCatalogSkillActive::class)->handle($skill, false, $admin);
    expect($skill->refresh()->is_active)->toBeFalse()->and($skill->updated_by)->toBe($admin->id);

    app(SetCatalogSkillActive::class)->handle($skill, true, $admin);
    expect($skill->refresh()->is_active)->toBeTrue();
});
