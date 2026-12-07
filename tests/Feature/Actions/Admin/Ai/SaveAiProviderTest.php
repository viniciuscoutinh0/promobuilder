<?php

declare(strict_types=1);

use App\Actions\Admin\Ai\SaveAiProvider;
use App\Ai\Agents\ModelCheckAgent;
use App\Ai\Tools\ReportCheck;
use App\Data\Ai\AiProviderData;
use App\Enums\AiDriver;
use App\Exceptions\Ai\AiModelCheckFailed;
use App\Models\AiProvider;
use App\Models\AiSettings;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Responses\Data\ToolCall;

function aiProviderData(array $overrides = []): AiProviderData
{
    return new AiProviderData(...[
        'name' => 'OpenAI',
        'driver' => AiDriver::OpenAi,
        'apiKey' => 'sk-live-1234abcd',
        'url' => null,
        'apiVersion' => null,
        'store' => false,
        ...$overrides,
    ]);
}

it('stores the provider with the key encrypted and records who saved it', function (): void {
    $admin = User::factory()->admin()->create();

    $provider = app(SaveAiProvider::class)->handle(null, aiProviderData(), $admin);

    expect($provider->refresh())
        ->api_key->toBe('sk-live-1234abcd')
        ->key_hint->toBe('abcd')
        ->updated_by->toBe($admin->id)
        ->and(DB::table('ai_providers')->value('api_key'))->not->toContain('sk-live')
        ->and($provider->toArray())->not->toHaveKey('api_key');
});

it('keeps the stored key when the edit leaves it blank', function (): void {
    $provider = AiProvider::factory()->create(['api_key' => 'old-key']);

    app(SaveAiProvider::class)->handle($provider, aiProviderData(['apiKey' => null, 'name' => 'Conta principal']), User::factory()->admin()->create());

    expect($provider->refresh())->api_key->toBe('old-key')->name->toBe('Conta principal');
});

it('drops the options another driver does not use', function (): void {
    $provider = app(SaveAiProvider::class)->handle(
        null,
        aiProviderData(['driver' => AiDriver::Anthropic, 'apiVersion' => '2025-04-01-preview', 'store' => true]),
        User::factory()->admin()->create(),
    );

    expect($provider->refresh())->api_version->toBeNull()->store->toBeFalse();
});

it('keeps the api version of an Azure provider', function (): void {
    $provider = app(SaveAiProvider::class)->handle(
        null,
        aiProviderData(['driver' => AiDriver::Azure, 'url' => 'https://pf.openai.azure.com', 'apiVersion' => '2025-04-01-preview']),
        User::factory()->admin()->create(),
    );

    expect($provider->refresh()->api_version)->toBe('2025-04-01-preview');
});

it('checks the models in use again when the connection changes, and keeps the old one if they fail', function (): void {
    $settings = AiSettings::factory()->create();
    $provider = $settings->codeModel->provider;
    $admin = User::factory()->admin()->create();

    ModelCheckAgent::fake(['OK']);
    expect(fn () => app(SaveAiProvider::class)->handle($provider, aiProviderData(['name' => $provider->name, 'apiKey' => 'sk-new-key-9999']), $admin))
        ->toThrow(AiModelCheckFailed::class)
        ->and($provider->fresh()->api_key)->not->toBe('sk-new-key-9999');

    ModelCheckAgent::fake([new ToolCall('call_1', ReportCheck::NAME, ['status' => 'ok']), 'OK']);
    app(SaveAiProvider::class)->handle($provider->fresh(), aiProviderData(['name' => $provider->name, 'apiKey' => 'sk-new-key-9999']), $admin);

    expect($provider->fresh()->api_key)->toBe('sk-new-key-9999');
});
