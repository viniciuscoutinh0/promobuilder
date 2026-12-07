<?php

declare(strict_types=1);

namespace App\Actions\Admin\Ai;

use App\Data\Ai\AiModelData;
use App\Exceptions\Ai\AiModelCheckFailed;
use App\Models\AiModel;
use App\Models\AiSettings;
use App\Models\User;
use App\Services\Ai\ModelCheck;
use Illuminate\Support\Facades\DB;

/**
 * A model in use that changes name or provider is checked again before the change counts (ADR 0009).
 */
final readonly class SaveAiModel
{
    public function __construct(private ModelCheck $check) {}

    /**
     * @throws AiModelCheckFailed
     */
    public function handle(?AiModel $model, AiModelData $data, User $by): AiModel
    {
        $model ??= new AiModel;

        return DB::transaction(function () use ($model, $data, $by): AiModel {
            $model->fill([
                'ai_provider_id' => $data->aiProviderId,
                'name' => $data->name,
                'input_price' => $data->inputPrice,
                'cache_read_price' => $data->cacheReadPrice,
                'cache_write_price' => $data->cacheWritePrice,
                'output_price' => $data->outputPrice,
                'updated_by' => $by->id,
            ]);

            $recheck = $model->exists && $model->isDirty(['name', 'ai_provider_id']) && in_array($model->id, AiSettings::current()->modelIds(), true);
            $model->save();

            if ($recheck) {
                $this->check->check($model->load('provider'));
            }

            return $model;
        });
    }
}
