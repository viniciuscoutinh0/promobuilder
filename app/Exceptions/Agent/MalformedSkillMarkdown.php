<?php

declare(strict_types=1);

namespace App\Exceptions\Agent;

final class MalformedSkillMarkdown extends AgentException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
