<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\Skills\CatalogSkillPrompt;
use App\Ai\Skills\PlatformSkills;
use App\Models\AgentSkill;
use App\Models\AgentSkillReference;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Loads a platform skill (ADR 0001) or a catalog skill this run may use (ADR 0008), or one of the
 * catalog skill's references.
 */
final readonly class LoadSkill implements Tool
{
    /**
     * @param  Collection<int, AgentSkill>  $catalog  Catalog skills this run may load, with their reference paths.
     */
    public function __construct(
        private PlatformSkills $skills,
        private Collection $catalog = new Collection,
        private CatalogSkillPrompt $prompt = new CatalogSkillPrompt,
    ) {}

    public function name(): string
    {
        return 'load_skill';
    }

    public function description(): string
    {
        return 'Load the instructions of one of your skills (listed in your instructions), or one reference file of a catalog skill. Load every skill that matches the task before writing code.';
    }

    public function handle(Request $request): string
    {
        $name = (string) $request['name'];
        $reference = trim((string) ($request['reference'] ?? ''));
        // Platform skills win a name clash: a catalog name is checked against them only when it is saved.
        $body = $this->skills->body($name);

        if ($body !== null) {
            return $reference === '' ? $body : "Error: the skill \"{$name}\" has no references.";
        }

        $skill = $this->catalog->firstWhere('name', $name);

        if ($skill instanceof AgentSkill) {
            return $reference === '' ? $this->prompt->loaded($skill) : $this->reference($skill, $reference);
        }

        return "Error: there is no skill named \"{$name}\". Available skills: {$this->available()}.";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Skill name, e.g. sqlite-data.')->required(),
            'reference' => $schema->string()->description('Optional: a reference path listed by a catalog skill, e.g. references/perception.md.'),
        ];
    }

    private function reference(AgentSkill $skill, string $path): string
    {
        $content = AgentSkillReference::query()->where('agent_skill_id', $skill->id)->where('path', $path)->value('content');

        if (is_string($content)) {
            return $content;
        }

        $paths = $skill->references->pluck('path')->join(', ');

        return "Error: the skill \"{$skill->name}\" has no reference \"{$path}\". Its references: ".($paths === '' ? 'none' : $paths).'.';
    }

    private function available(): string
    {
        return implode(', ', [
            ...$this->skills->names(),
            ...$this->catalog->pluck('name')->all(),
        ]);
    }
}
