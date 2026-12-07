<?php

declare(strict_types=1);

use App\Actions\Admin\Ai\SaveAiModel;
use App\Ai\Agents\ModelCheckAgent;
use App\Data\Ai\AiModelData;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiSettings;
use App\Models\User;

it('creates and edits a model with its prices', function (): void {
    $provider = AiProvider::factory()->create();
    $admin = User::factory()->admin()->create();

    $model = app(SaveAiModel::class)->handle(null, new AiModelData($provider->id, 'gpt-6.1-sol', '1.25', '0.125', null, '10'), $admin);

    expect($model->refresh())
        ->name->toBe('gpt-6.1-sol')
        ->input_price->toBe('1.2500')
        ->cache_read_price->toBe('0.1250')
        ->cache_write_price->toBeNull()
        ->output_price->toBe('10.0000')
        ->updated_by->toBe($admin->id);

    app(SaveAiModel::class)->handle($model, new AiModelData($provider->id, 'gpt-6.1-sol', null, null, null, null), $admin);

    expect(AiModel::query()->sole())->input_price->toBeNull()->output_price->toBeNull();
});

it('saves a model in use without a check when only its price changes', function (): void {
    $model = AiSettings::factory()->create()->codeModel;
    ModelCheckAgent::fake(['OK']);

    app(SaveAiModel::class)->handle($model, new AiModelData($model->ai_provider_id, $model->name, '3', null, null, '9'), User::factory()->admin()->create());

    expect($model->refresh()->input_price)->toBe('3.0000');
});
