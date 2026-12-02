<?php

declare(strict_types=1);

namespace App\Data\Skills;

final readonly class SkillReferenceData
{
    public function __construct(
        public string $path,
        public string $content,
    ) {}
}
