<?php

declare(strict_types=1);

use App\Actions\Admin\Ai\AssignAgentModel;
use App\Ai\Agents\ModelCheckAgent;
use App\Ai\Tools\ReportCheck;
use App\Enums\AgentModelRole;
use App\Exceptions\Ai\AiModelCheckFailed;
use App\Models\AiModel;
use App\Models\AiSettings;
use App\Models\User;
use Laravel\Ai\Responses\Data\ToolCall;

it('puts a model that passes the check in use', function (): void {
    $model = AiModel::factory()->create();
    $admin = User::factory()->admin()->create();
    ModelCheckAgent::fake([new ToolCall('call_1', ReportCheck::NAME, ['status' => 'ok']), 'OK']);

    app(AssignAgentModel::class)->handle(AgentModelRole::Code, $model, $admin);

    expect(AiSettings::query()->sole())->code_model_id->toBe($model->id)->updated_by->toBe($admin->id);
});

it('keeps the previous model when the new one fails the check', function (): void {
    $settings = AiSettings::factory()->create();
    $previous = $settings->code_model_id;
    ModelCheckAgent::fake(['OK']);

    expect(fn () => app(AssignAgentModel::class)->handle(AgentModelRole::Code, AiModel::factory()->create(), User::factory()->admin()->create()))
        ->toThrow(AiModelCheckFailed::class)
        ->and($settings->refresh()->code_model_id)->toBe($previous);
});

it('clears the autofix model without a check', function (): void {
    $settings = AiSettings::factory()->create(['autofix_model_id' => AiModel::factory()]);
    ModelCheckAgent::fake();

    app(AssignAgentModel::class)->handle(AgentModelRole::Autofix, null, User::factory()->admin()->create());

    expect($settings->refresh()->autofix_model_id)->toBeNull();
    ModelCheckAgent::assertNeverPrompted();
});
