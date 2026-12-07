<?php

declare(strict_types=1);

use App\Models\AiModel;
use App\Models\AiSettings;

it('lists each model some role uses once', function (): void {
    $code = AiModel::factory()->create();
    AiModel::factory()->create();
    AiSettings::factory()->create(['code_model_id' => $code->id, 'autofix_model_id' => $code->id]);

    expect(AiSettings::current()->modelIds())->toBe([$code->id]);
});

it('lists no model before the settings exist', function (): void {
    expect(AiSettings::current()->modelIds())->toBe([]);
});
