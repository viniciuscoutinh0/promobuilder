<?php

declare(strict_types=1);

use App\Actions\Admin\Ai\DeleteAiProvider;
use App\Exceptions\Ai\AiProviderInUse;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiSettings;

it('deletes the provider with its models', function (): void {
    $model = AiModel::factory()->create();
    AiSettings::factory()->create();

    app(DeleteAiProvider::class)->handle($model->provider);

    expect(AiProvider::query()->whereKey($model->ai_provider_id)->exists())->toBeFalse()
        ->and(AiModel::query()->whereKey($model->id)->exists())->toBeFalse();
});

it('refuses to delete a provider whose model is in use', function (): void {
    $settings = AiSettings::factory()->create();
    $provider = $settings->codeModel->provider;

    expect(fn () => app(DeleteAiProvider::class)->handle($provider))->toThrow(AiProviderInUse::class)
        ->and(AiProvider::query()->whereKey($provider->id)->exists())->toBeTrue()
        ->and(AiModel::query()->whereKey($settings->code_model_id)->exists())->toBeTrue();
});
