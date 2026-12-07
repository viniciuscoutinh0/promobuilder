<?php

declare(strict_types=1);

namespace App\Actions\Admin\Ai;

use App\Exceptions\Ai\AiModelInUse;
use App\Models\AiModel;
use App\Models\AiSettings;

final readonly class DeleteAiModel
{
    /**
     * @throws AiModelInUse
     */
    public function handle(AiModel $model): void
    {
        if (in_array($model->id, AiSettings::current()->modelIds(), true)) {
            throw AiModelInUse::for($model);
        }

        $model->delete();
    }
}
