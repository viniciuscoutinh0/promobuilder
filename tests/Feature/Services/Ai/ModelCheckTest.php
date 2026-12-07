<?php

declare(strict_types=1);

use App\Ai\Agents\ModelCheckAgent;
use App\Ai\Tools\ReportCheck;
use App\Exceptions\Ai\AiModelCheckFailed;
use App\Models\AiModel;
use App\Services\Ai\ModelCheck;
use Laravel\Ai\Responses\Data\ToolCall;

it('passes when the model calls the check tool', function (): void {
    $model = AiModel::factory()->create();
    ModelCheckAgent::fake([new ToolCall('call_1', ReportCheck::NAME, ['status' => 'ok']), 'OK']);

    app(ModelCheck::class)->check($model);

    ModelCheckAgent::assertPrompted(fn ($prompt): bool => $prompt->model === $model->name
        && $prompt->provider->name() === $model->provider->sdkName());
});

it('fails when the model answers without the tool', function (): void {
    ModelCheckAgent::fake(['OK']);

    expect(fn () => app(ModelCheck::class)->check(AiModel::factory()->create()))->toThrow(AiModelCheckFailed::class, 'without calling');
});

it('fails when the provider refuses the call', function (): void {
    ModelCheckAgent::fake(fn () => throw new RuntimeException('401 invalid key'));

    expect(fn () => app(ModelCheck::class)->check(AiModel::factory()->create()))->toThrow(AiModelCheckFailed::class, '401 invalid key');
});
