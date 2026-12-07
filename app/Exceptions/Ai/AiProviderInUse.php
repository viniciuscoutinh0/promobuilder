<?php

declare(strict_types=1);

namespace App\Exceptions\Ai;

use App\Models\AiProvider;

final class AiProviderInUse extends AiException
{
    public static function for(AiProvider $provider): self
    {
        return new self("AI provider [{$provider->id}] has a model in use.");
    }
}
