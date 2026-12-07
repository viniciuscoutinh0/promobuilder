<?php

declare(strict_types=1);

use App\Models\AiModel;
use App\Models\AiProvider;
use App\Services\Ai\AiProviders;
use Laravel\Ai\Ai;

it('registers the stored provider with its key and options', function (): void {
    $model = AiModel::factory()->for(AiProvider::factory()->azure()->state(['api_key' => 'az-key']), 'provider')->create(['name' => 'gpt-deploy']);

    $data = app(AiProviders::class)->register($model);
    $provider = Ai::textProvider($data->provider);

    expect($data)->model->toBe('gpt-deploy')->aiProviderId->toBe($model->ai_provider_id)->aiModelId->toBe($model->id)
        ->and($provider->driver())->toBe('azure')
        ->and($provider->providerCredentials())->toBe(['key' => 'az-key'])
        ->and($provider->additionalConfiguration())->toMatchArray(['url' => 'https://promofarma.openai.azure.com', 'api_version' => '2025-04-01-preview']);
});

it('registers a changed key on the next call', function (): void {
    $model = AiModel::factory()->create();
    app(AiProviders::class)->register($model);
    $model->provider->update(['api_key' => 'new-key']);

    $data = app(AiProviders::class)->register($model->refresh());

    expect(Ai::textProvider($data->provider)->providerCredentials())->toBe(['key' => 'new-key']);
});
