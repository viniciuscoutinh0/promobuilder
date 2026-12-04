<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Skills\ActivateProjectSkill;
use App\Actions\Skills\DeactivateProjectSkill;
use App\Ai\Skills\PlatformSkills;
use App\Data\Skills\SkillMarkdownData;
use App\Exceptions\Skills\ProjectSkillLimitReached;
use App\Exceptions\Skills\SkillNotAvailable;
use App\Models\AgentSkill;
use App\Models\Project;
use App\Queries\Skills\ProjectSkillsQuery;
use App\Queries\Skills\VisibleCatalogSkillsQuery;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The Habilidades tab of a project: catalog skills turned on for the agent, and the platform ones (ADR 0008).
 */
final class Skills extends Component
{
    #[Locked]
    public Project $project;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;
    }

    /**
     * Skills the person may turn on, plus any already on that they cannot pick themselves.
     *
     * @return Collection<int, AgentSkill>
     */
    #[Computed]
    public function catalog(): Collection
    {
        return $this->visible->merge($this->active)->unique('id')->sortBy('title', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * @return Collection<int, AgentSkill>
     */
    #[Computed]
    public function visible(): Collection
    {
        return app(VisibleCatalogSkillsQuery::class)->handle(Auth::user());
    }

    /**
     * @return Collection<int, AgentSkill>
     */
    #[Computed]
    public function active(): Collection
    {
        return app(ProjectSkillsQuery::class)->handle($this->project);
    }

    /**
     * Per catalog skill: on in the project, open to this person, and whether they may flip it now.
     * Someone else may have turned on a skill this person cannot pick: they may turn it off, not back on.
     *
     * At the limit, an inactive skill cannot be turned on either, and says why.
     *
     * @return array<int, array{active: bool, restricted: bool, toggleable: bool, full: bool}>
     */
    #[Computed]
    public function states(): array
    {
        $states = [];
        $full = $this->active->count() >= ActivateProjectSkill::LIMIT;

        foreach ($this->catalog as $skill) {
            $active = $this->active->contains($skill);
            $restricted = ! $this->visible->contains($skill);
            $blockedByLimit = ! $active && $full;
            $states[$skill->id] = [
                'active' => $active,
                'restricted' => $restricted,
                'toggleable' => $this->canEdit && ($active || (! $restricted && ! $blockedByLimit)),
                'full' => $blockedByLimit,
            ];
        }

        return $states;
    }

    /**
     * @return list<SkillMarkdownData>
     */
    #[Computed]
    public function platform(): array
    {
        return app(PlatformSkills::class)->all();
    }

    #[Computed]
    public function canEdit(): bool
    {
        return Auth::user()->can('update', $this->project);
    }

    public function toggle(int $id, ActivateProjectSkill $activate, DeactivateProjectSkill $deactivate): void
    {
        try {
            $this->authorize('update', $this->project);
        } catch (AuthorizationException) {
            Flux::toast('Sem permissão.', variant: 'danger');

            return;
        }

        $skill = AgentSkill::query()->findOrFail($id);

        if ($this->active->contains($skill)) {
            $deactivate->handle($this->project, $skill);
            $this->refresh();
            Flux::toast("{$skill->title} desativada no projeto.");

            return;
        }

        try {
            $activate->handle($this->project, $skill, Auth::user());
        } catch (SkillNotAvailable) {
            Flux::toast('Essa habilidade não está disponível para você.', variant: 'danger');

            return;
        } catch (ProjectSkillLimitReached) {
            Flux::toast('O projeto já tem '.ActivateProjectSkill::LIMIT.' habilidades ativas. Desative uma antes.', variant: 'warning');

            return;
        }

        $this->refresh();
        Flux::toast("{$skill->title} ativada no projeto.");
    }

    public function render(): View
    {
        return view('livewire.projects.skills', ['limit' => ActivateProjectSkill::LIMIT]);
    }

    private function refresh(): void
    {
        unset($this->active, $this->catalog, $this->states);
    }
}
