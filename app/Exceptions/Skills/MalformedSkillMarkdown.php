<?php

declare(strict_types=1);

namespace App\Exceptions\Skills;

final class MalformedSkillMarkdown extends SkillsException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
