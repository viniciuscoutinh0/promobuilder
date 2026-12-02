<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Actions\Skills\ResolveMessageSkills;
use App\Ai\Skills\AgentSkills;
use App\Data\Agent\AgentSkillData;
use App\Exceptions\Skills\SkillNotAvailable;
use App\Exceptions\Skills\TooManyMessageSkills;
use App\Models\AgentSkill;
use App\Queries\Skills\VisibleCatalogSkillsQuery;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;

/**
 * Catalog skills tagged on the request being written (ADR 0008): the skill picker of the composer,
 * opened from the + menu or by typing "/". The component sends `skillIds` with the request.
 */
trait TagsSkills
{
    /** @var list<int> */
    public array $skillIds = [];

    /**
     * @return Collection<int, AgentSkill>
     */
    #[Computed]
    public function catalogSkills(): Collection
    {
        return app(VisibleCatalogSkillsQuery::class)->handle(Auth::user());
    }

    /**
     * @return Collection<int, AgentSkill>
     */
    #[Computed]
    public function taggedSkills(): Collection
    {
        $skills = $this->catalogSkills->keyBy('id');

        return new Collection(array_values(array_filter(array_map(fn (int $id): ?AgentSkill => $skills->get($id), $this->skillIds))));
    }

    /**
     * What the picker lists, as plain data for Alpine.
     *
     * @return array{catalog: list<array{id: int, title: string, name: string, description: string, author: ?string, active: bool}>, platform: list<array{name: string, description: string}>}
     */
    #[Computed]
    public function skillPicker(): array
    {
        $active = $this->projectSkillIds();

        return [
            'catalog' => $this->catalogSkills->map(fn (AgentSkill $skill): array => [
                'id' => $skill->id,
                'title' => $skill->title,
                'name' => $skill->name,
                'description' => $skill->description,
                'author' => $skill->creator?->name,
                'active' => in_array($skill->id, $active, true),
            ])->values()->all(),
            'platform' => array_map(fn (AgentSkillData $skill): array => [
                'name' => $skill->name,
                'description' => $skill->description,
            ], app(AgentSkills::class)->all()),
        ];
    }

    public function tagSkill(int $id): void
    {
        try {
            $this->skillIds = app(ResolveMessageSkills::class)->handle(Auth::user(), [...$this->skillIds, $id]);
        } catch (TooManyMessageSkills) {
            Flux::toast('Escolha até '.ResolveMessageSkills::LIMIT.' habilidades por pedido.', variant: 'warning');
        } catch (SkillNotAvailable) {
            Flux::toast('Essa habilidade não está disponível para você.', variant: 'danger');
        }

        unset($this->taggedSkills);
    }

    public function untagSkill(int $id): void
    {
        $this->skillIds = array_values(array_filter($this->skillIds, fn (int $tagged): bool => $tagged !== $id));
        unset($this->taggedSkills);
    }

    /**
     * Catalog skills already turned on in the project, marked in the picker. None on a new project.
     *
     * @return list<int>
     */
    protected function projectSkillIds(): array
    {
        return [];
    }
}
