<?php

declare(strict_types=1);

use App\Enums\AgentModelRole;
use App\Models\AiModel;
use App\Models\AiSettings;
use App\Queries\Ai\AgentModelQuery;

it('returns the model of each role', function (): void {
    $settings = AiSettings::factory()->create(['autofix_model_id' => AiModel::factory()]);

    expect(app(AgentModelQuery::class)->handle(AgentModelRole::Code)->id)->toBe($settings->code_model_id)
        ->and(app(AgentModelQuery::class)->handle(AgentModelRole::Autofix)->id)->toBe($settings->autofix_model_id);
});

it('runs the last repair attempt on the code model when autofix has none', function (): void {
    $settings = AiSettings::factory()->create();

    expect(app(AgentModelQuery::class)->handle(AgentModelRole::Autofix)->id)->toBe($settings->code_model_id);
});

it('returns null when nothing is configured', function (): void {
    expect(app(AgentModelQuery::class)->handle(AgentModelRole::Code))->toBeNull();

    AiSettings::factory()->empty()->create();

    expect(app(AgentModelQuery::class)->handle(AgentModelRole::Autofix))->toBeNull();
});
