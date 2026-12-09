<?php

declare(strict_types=1);

namespace App\Data\Skills;

use App\Enums\ProjectKind;

/**
 * A parsed SKILL.md: the frontmatter's name and description, and the instructions after it.
 */
final readonly class SkillMarkdownData
{
    /**
     * @param  list<ProjectKind>  $types  kinds of project the skill serves (ADR 0014); apps when the frontmatter names none
     */
    public function __construct(
        public string $name,
        public string $description,
        public string $body,
        public array $types = [ProjectKind::App],
    ) {}

    public function serves(ProjectKind $kind): bool
    {
        return in_array($kind, $this->types, true);
    }
}
