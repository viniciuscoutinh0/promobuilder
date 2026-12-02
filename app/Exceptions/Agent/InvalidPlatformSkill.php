<?php

declare(strict_types=1);

namespace App\Exceptions\Agent;

final class InvalidPlatformSkill extends AgentException
{
    public static function for(string $directory, string $reason): self
    {
        return new self("Platform skill [{$directory}] is invalid: {$reason}");
    }
}
