<?php

declare(strict_types=1);

use App\Actions\Admin\Ai\DeleteAiModel;
use App\Exceptions\Ai\AiModelInUse;
use App\Models\AiModel;
use App\Models\AiSettings;

it('deletes a model no role uses', function (): void {
    AiSettings::factory()->create();
    $model = AiModel::factory()->create();

    app(DeleteAiModel::class)->handle($model);

    expect(AiModel::query()->whereKey($model->id)->exists())->toBeFalse();
});

it('refuses to delete a model in use', function (string $column): void {
    $model = AiModel::factory()->create();
    AiSettings::factory()->create(['code_model_id' => AiModel::factory(), $column => $model->id]);

    expect(fn () => app(DeleteAiModel::class)->handle($model))->toThrow(AiModelInUse::class)
        ->and(AiModel::query()->whereKey($model->id)->exists())->toBeTrue();
})->with(['code_model_id', 'autofix_model_id']);
