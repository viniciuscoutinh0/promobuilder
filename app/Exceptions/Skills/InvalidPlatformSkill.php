<?php

declare(strict_types=1);

namespace App\Exceptions\Skills;

final class InvalidPlatformSkill extends SkillsException
{
    public static function for(string $directory, string $reason): self
    {
        return new self("Platform skill [{$directory}] is invalid: {$reason}");
    }
}
