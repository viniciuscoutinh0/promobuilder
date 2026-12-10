<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Actions\Skills\ResolveMessageSkills;
use App\Enums\ProjectKind;
use App\Exceptions\Skills\SkillNotAvailable;
use App\Exceptions\Skills\TooManyMessageSkills;
use App\Models\AgentSkill;
use App\Models\Project;
use App\Queries\Skills\SkillPickerQuery;
use App\Queries\Skills\VisibleCatalogSkillsQuery;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;

/**
 * Catalog skills tagged on the request being written (ADR 0008), picked in the composer's skill picker.
 */
trait TagsSkills
{
    /** @var list<int> */
    public array $skillIds = [];

    /**
     * @return array{catalog: list<array{id: int, title: string, description: string, author: ?string, active: bool}>, platform: list<array{name: string, description: string}>}
     */
    #[Computed]
    public function skillPicker(): array
    {
        return app(SkillPickerQuery::class)->handle(Auth::user(), $this->skillPickerKind(), $this->skillPickerProject());
    }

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

    public function tagSkill(int $id): void
    {
        try {
            $this->skillIds = app(ResolveMessageSkills::class)->handle(Auth::user(), [...$this->skillIds, $id]);
        } catch (TooManyMessageSkills) {
            Flux::toast('Escolha até '.ResolveMessageSkills::LIMIT.' habilidades por pedido.', variant: 'warning');
        } catch (SkillNotAvailable $exception) {
            Flux::toast($exception->notice(), variant: 'danger');
        }

        unset($this->taggedSkills);
    }

    public function untagSkill(int $id): void
    {
        $this->skillIds = array_values(array_filter($this->skillIds, fn (int $tagged): bool => $tagged !== $id));
        unset($this->taggedSkills);
    }

    /**
     * The project whose active skills the picker marks, or null before there is one.
     */
    abstract private function skillPickerProject(): ?Project;

    /**
     * The kind of project whose platform skills the picker lists.
     */
    abstract private function skillPickerKind(): ProjectKind;

    /**
     * A tagged skill was turned off or restricted after it was picked: drop the tags and say so.
     */
    private function forgetUnavailableSkills(): void
    {
        $this->skillIds = [];
        unset($this->taggedSkills, $this->catalogSkills);
        Flux::toast('Uma habilidade escolhida não está mais disponível. Escolha de novo.', variant: 'warning');
    }
}
