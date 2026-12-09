<?php

declare(strict_types=1);

namespace App\Data\Skills;

/**
 * A parsed SKILL.md: the frontmatter's name and description, and the instructions after it.
 */
final readonly class SkillMarkdownData
{
    /**
     * @param  array<array-key, mixed>  $frontmatter  every field of the frontmatter, name and description included
     */
    public function __construct(
        public string $name,
        public string $description,
        public string $body,
        public array $frontmatter = [],
    ) {}
}
