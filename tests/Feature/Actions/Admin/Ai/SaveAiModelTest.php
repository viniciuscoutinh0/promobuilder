<?php

declare(strict_types=1);

use App\Actions\Admin\Ai\SaveAiModel;
use App\Data\Ai\AiModelData;
use App\Models\AiModel;
use App\Models\AiProvider;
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
