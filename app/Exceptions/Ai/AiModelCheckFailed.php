<?php

declare(strict_types=1);

namespace App\Exceptions\Ai;

use App\Models\AiModel;
use Throwable;

final class AiModelCheckFailed extends AiException
{
    public static function because(AiModel $model, Throwable $previous): self
    {
        return new self("AI model [{$model->id}] failed its check: {$previous->getMessage()}", previous: $previous);
    }

    public static function withoutToolCall(AiModel $model): self
    {
        return new self("AI model [{$model->id}] answered without calling the check tool.");
    }
}
