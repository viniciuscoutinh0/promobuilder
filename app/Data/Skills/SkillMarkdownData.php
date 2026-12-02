<?php

declare(strict_types=1);

namespace App\Data\Skills;

/**
 * A parsed SKILL.md: the frontmatter's name and description, and the instructions after it.
 */
final readonly class SkillMarkdownData
{
    public function __construct(
        public string $name,
        public string $description,
        public string $body,
    ) {}
}
