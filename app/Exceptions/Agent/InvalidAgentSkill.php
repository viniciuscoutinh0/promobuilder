<?php

declare(strict_types=1);

namespace App\Exceptions\Agent;

final class InvalidAgentSkill extends AgentException
{
    public static function for(string $directory, string $reason): self
    {
        return new self("Agent skill [{$directory}] is invalid: {$reason}");
    }
}
