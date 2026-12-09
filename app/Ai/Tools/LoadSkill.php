<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\Skills\CatalogSkillPrompt;
use App\Ai\Tools\Concerns\MapsToolErrors;
use App\Data\Skills\SkillMarkdownData;
use App\Enums\ProjectKind;
use App\Exceptions\Agent\ToolFailed;
use App\Models\AgentSkill;
use App\Models\AgentSkillReference;
use App\Services\Skills\PlatformSkills;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Ai\Tools\Request;

/**
 * Loads a platform skill (ADR 0001) or a catalog skill this run may use (ADR 0008), or one of the
 * catalog skill's references.
 */
final readonly class LoadSkill implements AgentTool
{
    use MapsToolErrors;

    public const string NAME = 'load_skill';

    /**
     * @param  Collection<int, AgentSkill>  $catalog  Catalog skills this run may load, queried withReferencePaths().
     */
    public function __construct(
        private PlatformSkills $skills,
        private Collection $catalog,
        private ProjectKind $kind = ProjectKind::App,
    ) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function activityLabel(array $arguments): string
    {
        return 'Carregando instruções';
    }

    public function description(): string
    {
        return 'Load the instructions of one of your skills (listed in your instructions), or one reference file of a catalog skill. Load every skill that matches the task before writing code.';
    }

    private function run(Request $request): string
    {
        $name = (string) $request['name'];
        $reference = trim((string) ($request['reference'] ?? ''));
        // Platform skills win a name clash: a catalog name is checked against them only when it is saved.
        $body = $this->skills->body($name, $this->kind);

        if ($body !== null) {
            return $reference === '' ? $body : throw ToolFailed::because("the skill \"{$name}\" has no references.");
        }

        $skill = $this->catalog->firstWhere('name', $name);

        if ($skill instanceof AgentSkill) {
            return $reference === '' ? (new CatalogSkillPrompt)->loaded($skill) : $this->reference($skill, $reference);
        }

        throw ToolFailed::because("there is no skill named \"{$name}\". Available skills: {$this->available()}.");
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

        throw ToolFailed::because("the skill \"{$skill->name}\" has no reference \"{$path}\". Its references: ".($paths === '' ? 'none' : $paths).'.');
    }

    private function available(): string
    {
        return implode(', ', [
            ...array_map(fn (SkillMarkdownData $skill): string => $skill->name, $this->skills->forKind($this->kind)),
            ...$this->catalog->pluck('name')->all(),
        ]);
    }
}
