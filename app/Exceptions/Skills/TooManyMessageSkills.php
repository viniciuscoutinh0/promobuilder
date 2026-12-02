<?php

declare(strict_types=1);

namespace App\Exceptions\Skills;

final class TooManyMessageSkills extends SkillsException
{
    public static function limit(int $limit): self
    {
        return new self("A request takes at most {$limit} skills.");
    }
}
