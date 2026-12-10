<?php

declare(strict_types=1);

namespace App\Services\Skills;

use App\Data\Skills\SkillMarkdownData;
use App\Enums\ProjectKind;
use App\Exceptions\Skills\InvalidPlatformSkill;
use App\Exceptions\Skills\MalformedSkillMarkdown;
use Illuminate\Support\Facades\File;

/**
 * The coding agent's skills: instructions for one kind of task, kept out of the system prompt
 * until the agent asks for them (ADR 0001). Each lives in <name>/SKILL.md with a YAML frontmatter
 * holding its name, a description that tells the agent when to load it and the kinds of project it
 * serves (`types: [app, deck]`, apps when left out; ADR 0014).
 *
 * They ship with the code, so a malformed one is a bug of the release, not of the request: it throws
 * InvalidPlatformSkill.
 */
final readonly class PlatformSkills
{
    public function __construct(private SkillMarkdown $markdown) {}

    /**
     * @return list<SkillMarkdownData> Sorted by name.
     *
     * @throws InvalidPlatformSkill
     */
    public function all(): array
    {
        return once(function (): array {
            $skills = [];

            foreach (File::directories((string) config('promobuilder.agent_skills_path')) as $path) {
                $skills[] = $this->parse(basename($path), File::get($path.'/SKILL.md'));
            }

            usort($skills, fn (SkillMarkdownData $a, SkillMarkdownData $b): int => strcmp($a->name, $b->name));

            return $skills;
        });
    }

    /**
     * The skills of one kind of project (ADR 0014).
     *
     * @return list<SkillMarkdownData> Sorted by name.
     */
    public function forKind(ProjectKind $kind): array
    {
        return array_values(array_filter($this->all(), fn (SkillMarkdownData $skill): bool => in_array($kind, $this->types($skill), true)));
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(fn (SkillMarkdownData $skill): string => $skill->name, $this->all());
    }

    private function parse(string $directory, string $contents): SkillMarkdownData
    {
        try {
            $skill = $this->markdown->parse($contents);
        } catch (MalformedSkillMarkdown $exception) {
            throw InvalidPlatformSkill::for($directory, $exception->getMessage());
        }

        if ($skill->name !== $directory) {
            throw InvalidPlatformSkill::for($directory, '"name" must match the directory name.');
        }

        $this->types($skill);

        return $skill;
    }

    /**
     * @return list<ProjectKind>
     *
     * @throws InvalidPlatformSkill
     */
    private function types(SkillMarkdownData $skill): array
    {
        $types = $skill->frontmatter['types'] ?? null;

        if ($types === null) {
            return [ProjectKind::App];
        }

        if (! is_array($types) || ! array_is_list($types) || $types === []) {
            throw InvalidPlatformSkill::for($skill->name, '"types" must be a list of project kinds, e.g. [app, deck].');
        }

        return array_map(
            fn (mixed $type): ProjectKind => (is_string($type) ? ProjectKind::tryFrom($type) : null)
                ?? throw InvalidPlatformSkill::for($skill->name, '"types" may only name '.implode(', ', array_column(ProjectKind::cases(), 'value')).'.'),
            $types,
        );
    }
}
