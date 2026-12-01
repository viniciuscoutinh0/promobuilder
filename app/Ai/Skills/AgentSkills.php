<?php

declare(strict_types=1);

namespace App\Ai\Skills;

use App\Data\Agent\AgentSkillData;
use App\Exceptions\Agent\InvalidAgentSkill;
use Illuminate\Support\Facades\File;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * The coding agent's skills: instructions for one kind of task, kept out of the system prompt
 * until the agent asks for them (ADR 0001). Each lives in <name>/SKILL.md with a YAML frontmatter
 * holding its name and a description that tells the agent when to load it.
 */
final readonly class AgentSkills
{
    private const string FRONTMATTER = '/\A---\R(.*?)\R---\R(.*)\z/s';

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
        if (! preg_match(self::FRONTMATTER, $contents, $parts)) {
            throw InvalidAgentSkill::for($directory, 'SKILL.md must start with a --- frontmatter block.');
        }

        try {
            $meta = Yaml::parse($parts[1]);
        } catch (ParseException $exception) {
            throw InvalidAgentSkill::for($directory, $exception->getMessage());
        }

        $name = is_array($meta) ? ($meta['name'] ?? null) : null;
        $description = is_array($meta) ? ($meta['description'] ?? null) : null;
        $body = trim($parts[2]);

        if ($name !== $directory) {
            throw InvalidAgentSkill::for($directory, '"name" must match the directory name.');
        }
        if (! is_string($description) || trim($description) === '') {
            throw InvalidAgentSkill::for($directory, '"description" is required.');
        }
        if ($body === '') {
            throw InvalidAgentSkill::for($directory, 'the body is empty.');
        }

        return new AgentSkillData($name, trim($description), $body);
    }
}
