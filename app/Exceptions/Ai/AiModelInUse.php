<?php

declare(strict_types=1);

namespace App\Exceptions\Ai;

use App\Models\AiModel;

final class AiModelInUse extends AiException
{
    public static function for(AiModel $model): self
    {
        return new self("AI model [{$model->id}] is in use.");
    }
}
