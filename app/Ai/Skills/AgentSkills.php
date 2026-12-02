<?php

declare(strict_types=1);

namespace App\Ai\Skills;

use App\Data\Agent\AgentSkillData;
use App\Exceptions\Agent\InvalidAgentSkill;
use App\Exceptions\Agent\MalformedSkillMarkdown;
use Illuminate\Support\Facades\File;

/**
 * The coding agent's skills: instructions for one kind of task, kept out of the system prompt
 * until the agent asks for them (ADR 0001). Each lives in <name>/SKILL.md with a YAML frontmatter
 * holding its name and a description that tells the agent when to load it.
 */
final readonly class AgentSkills
{
    public function __construct(private SkillMarkdown $markdown) {}

    /**
     * @return list<AgentSkillData> Sorted by name.
     */
    public function all(): array
    {
        $directory = (string) config('promobuilder.agent_skills_path');
        $skills = [];

        foreach (File::directories($directory) as $path) {
            $skills[] = $this->parse(basename($path), File::get($path.'/SKILL.md'));
        }

        usort($skills, fn (AgentSkillData $a, AgentSkillData $b): int => strcmp($a->name, $b->name));

        return $skills;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(fn (AgentSkillData $skill): string => $skill->name, $this->all());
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

    private function parse(string $directory, string $contents): AgentSkillData
    {
        try {
            $skill = $this->markdown->parse($contents);
        } catch (MalformedSkillMarkdown $exception) {
            throw InvalidAgentSkill::for($directory, $exception->getMessage());
        }

        if ($skill['name'] !== $directory) {
            throw InvalidAgentSkill::for($directory, '"name" must match the directory name.');
        }

        return new AgentSkillData($skill['name'], $skill['description'], $skill['body']);
    }
}
