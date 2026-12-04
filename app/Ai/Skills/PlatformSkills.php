<?php

declare(strict_types=1);

namespace App\Ai\Skills;

use App\Data\Skills\SkillMarkdownData;
use App\Exceptions\Skills\InvalidPlatformSkill;
use App\Exceptions\Skills\MalformedSkillMarkdown;
use App\Services\Skills\SkillMarkdown;
use Illuminate\Support\Facades\File;

/**
 * The coding agent's skills: instructions for one kind of task, kept out of the system prompt
 * until the agent asks for them (ADR 0001). Each lives in <name>/SKILL.md with a YAML frontmatter
 * holding its name and a description that tells the agent when to load it.
 *
 * They ship with the code, so a malformed one is a bug of the release, not of the request: it throws
 * InvalidPlatformSkill, and PlatformSkillsTest checks every shipped skill parses.
 */
final readonly class PlatformSkills
{
    public function __construct(private SkillMarkdown $markdown) {}

    /**
     * Read once per instance: load_skill asks for a body and then for the names.
     *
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
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(fn (SkillMarkdownData $skill): string => $skill->name, $this->all());
    }

    public function body(string $name): ?string
    {
        foreach ($this->all() as $skill) {
            if ($skill->name === $name) {
                return $skill->body;
            }
        }

        return null;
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

        return $skill;
    }
}
