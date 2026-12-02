<?php

declare(strict_types=1);

namespace App\Ai\Skills;

use App\Data\Agent\PlatformSkillData;
use App\Exceptions\Agent\InvalidPlatformSkill;
use App\Exceptions\Agent\MalformedSkillMarkdown;
use Illuminate\Support\Facades\File;

/**
 * The coding agent's skills: instructions for one kind of task, kept out of the system prompt
 * until the agent asks for them (ADR 0001). Each lives in <name>/SKILL.md with a YAML frontmatter
 * holding its name and a description that tells the agent when to load it.
 */
final readonly class PlatformSkills
{
    public function __construct(private SkillMarkdown $markdown) {}

    /**
     * @return list<PlatformSkillData> Sorted by name.
     */
    public function all(): array
    {
        $directory = (string) config('promobuilder.agent_skills_path');
        $skills = [];

        foreach (File::directories($directory) as $path) {
            $skills[] = $this->parse(basename($path), File::get($path.'/SKILL.md'));
        }

        usort($skills, fn (PlatformSkillData $a, PlatformSkillData $b): int => strcmp($a->name, $b->name));

        return $skills;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(fn (PlatformSkillData $skill): string => $skill->name, $this->all());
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

    private function parse(string $directory, string $contents): PlatformSkillData
    {
        try {
            $skill = $this->markdown->parse($contents);
        } catch (MalformedSkillMarkdown $exception) {
            throw InvalidPlatformSkill::for($directory, $exception->getMessage());
        }

        if ($skill->name !== $directory) {
            throw InvalidPlatformSkill::for($directory, '"name" must match the directory name.');
        }

        return new PlatformSkillData($skill->name, $skill->description, $skill->body);
    }
}
