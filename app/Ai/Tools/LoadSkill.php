<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\Skills\AgentSkills;
use App\Data\Agent\AgentSkillData;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

final readonly class LoadSkill implements Tool
{
    public function __construct(private AgentSkills $skills) {}

    public function name(): string
    {
        return 'load_skill';
    }

    public function description(): string
    {
        return 'Load the instructions of one of your skills (listed in your instructions). Load every skill that matches the task before writing code.';
    }

    public function handle(Request $request): string
    {
        $name = (string) $request['name'];
        $body = $this->skills->body($name);

        if ($body !== null) {
            return $body;
        }

        $available = implode(', ', array_map(fn (AgentSkillData $skill): string => $skill->name, $this->skills->all()));

        return "Error: there is no skill named \"{$name}\". Available skills: {$available}.";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Skill name, e.g. sqlite-data.')->required(),
        ];
    }
}
