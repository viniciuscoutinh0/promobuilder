<?php

declare(strict_types=1);

use App\Models\AiProvider;
use App\Models\AiSettings;

function runAiImport(): void
{
    (require database_path('migrations/2026_12_07_140210_import_ai_configuration_from_env.php'))->up();
}

it('moves the provider and the two models of the env into the database', function (): void {
    config()->set('promobuilder.ai_import', ['key' => 'sk-env', 'url' => null, 'store' => false, 'code_model' => 'gpt-code', 'autofix_model' => 'gpt-smart']);

    runAiImport();

    $provider = AiProvider::query()->sole();
    $settings = AiSettings::query()->sole();
    expect($provider)->api_key->toBe('sk-env')->driver->value->toBe('openai')
        ->and($settings->codeModel->name)->toBe('gpt-code')
        ->and($settings->autofixModel->name)->toBe('gpt-smart')
        ->and($provider->models()->count())->toBe(2);
});

it('imports one model when both roles used the same', function (): void {
    config()->set('promobuilder.ai_import', ['key' => 'sk-env', 'code_model' => 'gpt-code', 'autofix_model' => 'gpt-code']);

    runAiImport();

    $settings = AiSettings::query()->sole();
    expect($settings->code_model_id)->toBe($settings->autofix_model_id);
});

it('imports nothing without models or when providers exist', function (): void {
    config()->set('promobuilder.ai_import', ['key' => null, 'code_model' => null, 'autofix_model' => null]);
    runAiImport();
    expect(AiProvider::query()->exists())->toBeFalse();

    AiProvider::factory()->create();
    config()->set('promobuilder.ai_import', ['key' => 'sk-env', 'code_model' => 'gpt-code', 'autofix_model' => null]);
    runAiImport();
    expect(AiProvider::query()->count())->toBe(1)->and(AiSettings::query()->exists())->toBeFalse();
});
