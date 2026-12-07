<?php

declare(strict_types=1);

use App\Models\AiModel;
use App\Models\AiSettings;
use App\Queries\Ai\ModelsInUseQuery;

it('lists each model some role uses once', function (): void {
    $code = AiModel::factory()->create();
    AiModel::factory()->create();
    AiSettings::factory()->create(['code_model_id' => $code->id, 'autofix_model_id' => $code->id]);

    expect(app(ModelsInUseQuery::class)->handle())->toBe([$code->id]);
});

it('lists nothing before the settings exist', function (): void {
    expect(app(ModelsInUseQuery::class)->handle())->toBe([]);
});
