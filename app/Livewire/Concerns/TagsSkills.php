<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Actions\Skills\ResolveMessageSkills;
use App\Exceptions\Skills\SkillNotAvailable;
use App\Exceptions\Skills\TooManyMessageSkills;
use App\Models\AgentSkill;
use App\Queries\Skills\VisibleCatalogSkillsQuery;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;

/**
 * Catalog skills tagged on the request being written (ADR 0008), picked in the composer's skill picker
 * (fed by SkillPickerQuery). The component sends `skillIds` with the request.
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
     * A tagged skill was turned off or restricted after it was picked: drop the tags and say so.
     */
    private function forgetUnavailableSkills(): void
    {
        $this->skillIds = [];
        unset($this->taggedSkills, $this->catalogSkills);
        Flux::toast('Uma habilidade escolhida não está mais disponível. Escolha de novo.', variant: 'warning');
    }
}
