<?php

declare(strict_types=1);

namespace App\Exceptions\Ai;

use App\Enums\AgentModelRole;

final class AiNotConfigured extends AiException
{
    public static function for(AgentModelRole $role): self
    {
        return new self("No AI model is configured for [{$role->value}].");
    }
}
