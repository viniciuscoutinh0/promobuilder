<?php

declare(strict_types=1);

namespace App\Actions\Admin\Ai;

use App\Data\Ai\AiModelData;
use App\Models\AiModel;
use App\Models\User;

final readonly class SaveAiModel
{
    public function handle(?AiModel $model, AiModelData $data, User $by): AiModel
    {
        $model ??= new AiModel;

        $model->fill([
            'ai_provider_id' => $data->aiProviderId,
            'name' => $data->name,
            'input_price' => $data->inputPrice,
            'cache_read_price' => $data->cacheReadPrice,
            'cache_write_price' => $data->cacheWritePrice,
            'output_price' => $data->outputPrice,
            'updated_by' => $by->id,
        ])->save();

        return $model;
    }
}
