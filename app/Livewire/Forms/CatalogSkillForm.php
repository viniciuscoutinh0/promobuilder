<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Data\Skills\CatalogSkillData;
use App\Data\Skills\SkillPackageData;
use App\Data\Skills\SkillReferenceData;
use App\Models\AgentSkill;
use App\Rules\MaxBytes;
use App\Rules\NotPlatformSkillName;
use App\Rules\SkillReferencePath;
use App\Services\Skills\SkillPackageLimits;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Form;

final class CatalogSkillForm extends Form
{
    #[Locked]
    public ?AgentSkill $skill = null;

    public string $name = '';

    public string $title = '';

    public string $description = '';

    public string $body = '';

    /** @var list<array{path: string, content: string}> */
    public array $references = [];

    /** @var list<int> */
    public array $group_ids = [];

    public bool $is_active = true;

    public function fillFrom(AgentSkill $skill): void
    {
        $this->skill = $skill;
        $this->name = $skill->name;
        $this->title = $skill->title;
        $this->description = $skill->description;
        $this->body = $skill->body;
        $this->references = $skill->references()->get(['path', 'content'])
            ->map(fn ($reference): array => ['path' => $reference->path, 'content' => $reference->content])->values()->all();
        $this->group_ids = $skill->groups()->pluck('groups.id')->map(fn (mixed $id): int => (int) $id)->all();
        $this->is_active = $skill->is_active;
    }

    /**
     * Fills the fields from an uploaded .zip; the skill being edited and its groups stay.
     */
    public function fillFromPackage(SkillPackageData $package): void
    {
        $this->name = $package->name;
        $this->title = $package->title;
        $this->description = $package->description;
        $this->body = $package->body;
        $this->references = array_map(
            fn (SkillReferenceData $reference): array => ['path' => $reference->path, 'content' => $reference->content],
            $package->references,
        );
    }

    public function addReference(): void
    {
        $this->references[] = ['path' => 'references/', 'content' => ''];
    }

    public function removeReference(int $index): void
    {
        unset($this->references[$index]);
        $this->references = array_values($this->references);
    }

    public function toData(): CatalogSkillData
    {
        $data = $this->validate();

        return new CatalogSkillData(
            name: $data['name'],
            title: $data['title'],
            description: $data['description'],
            body: $data['body'],
            references: array_values(array_map(
                fn (array $reference): SkillReferenceData => new SkillReferenceData($reference['path'], $reference['content']),
                $data['references'] ?? [],
            )),
            groupIds: array_values(array_map(intval(...), $data['group_ids'] ?? [])),
            isActive: (bool) $data['is_active'],
        );
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:64', 'regex:'.SkillPackageLimits::NAME, Rule::unique('agent_skills', 'name')->ignore($this->skill?->id), new NotPlatformSkillName],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
            'body' => ['required', 'string', new MaxBytes(SkillPackageLimits::MAX_BODY_BYTES)],
            'references' => ['array', 'max:'.SkillPackageLimits::MAX_REFERENCES],
            'references.*.path' => ['required', 'string', 'max:255', 'distinct', new SkillReferencePath],
            'references.*.content' => ['required', 'string', new MaxBytes(SkillPackageLimits::MAX_REFERENCE_BYTES)],
            'group_ids' => ['array'],
            'group_ids.*' => ['integer', 'exists:groups,id'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'name.regex' => 'Use letras minúsculas, números e hífens (ex.: tom-de-voz).',
        ];
    }
}
