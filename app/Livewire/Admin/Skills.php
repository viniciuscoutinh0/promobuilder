<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Actions\Skills\DeleteCatalogSkill;
use App\Actions\Skills\SaveCatalogSkill;
use App\Actions\Skills\SetCatalogSkillActive;
use App\Ai\Skills\SkillPackageLimits;
use App\Ai\Skills\SkillPackageReader;
use App\Exceptions\Skills\CatalogSkillStillActive;
use App\Exceptions\Skills\InvalidSkillPackage;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Livewire\Forms\CatalogSkillForm;
use App\Models\AgentSkill;
use App\Models\Group;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Catalog skills (ADR 0008). Single component: the list has no pagination or filters (see the Livewire rule).
 */
#[Title('Habilidades')]
final class Skills extends Component
{
    use AuthorizesAdmin;
    use WithFileUploads;

    public CatalogSkillForm $form;

    /** A skill .zip; reading it fills the form, saving is a separate step. */
    #[Validate(['file', 'max:'.SkillPackageLimits::MAX_PACKAGE_KB, 'extensions:zip'])]
    public ?TemporaryUploadedFile $package = null;

    /** @var list<string> Files the last .zip held that were left out. */
    public array $ignoredFiles = [];

    /**
     * @return Collection<int, AgentSkill>
     */
    #[Computed]
    public function skills(): Collection
    {
        return AgentSkill::query()
            ->with(['groups:id,name', 'editor:id,name'])
            ->withCount('references')
            ->orderBy('title')
            ->get();
    }

    /**
     * @return Collection<int, Group>
     */
    #[Computed]
    public function groups(): Collection
    {
        return Group::query()->orderBy('name')->get(['id', 'name']);
    }

    public function create(): void
    {
        if (! $this->may('create', AgentSkill::class)) {
            return;
        }

        $this->form->reset();
        $this->reset('package', 'ignoredFiles');
        $this->resetValidation();
        Flux::modal('skill-form')->show();
    }

    public function edit(int $id): void
    {
        $skill = AgentSkill::query()->findOrFail($id);

        if (! $this->may('update', $skill)) {
            return;
        }

        $this->reset('package', 'ignoredFiles');
        $this->resetValidation();
        $this->form->fillFrom($skill);
        Flux::modal('skill-form')->show();
    }

    public function updatedPackage(SkillPackageReader $reader): void
    {
        if (! $this->mayEditForm()) {
            return;
        }

        $this->validateOnly('package');

        try {
            $package = $reader->read($this->package->getRealPath());
        } catch (InvalidSkillPackage $exception) {
            $this->addError('package', $exception->problem->label($exception->detail));

            return;
        } finally {
            $this->package?->delete();
            $this->package = null;
        }

        $this->form->fillFromPackage($package);
        $this->ignoredFiles = $package->ignored;
        $this->resetValidation('form.*');
    }

    public function addReference(): void
    {
        if ($this->mayEditForm()) {
            $this->form->addReference();
        }
    }

    public function removeReference(int $index): void
    {
        if ($this->mayEditForm()) {
            $this->form->removeReference($index);
        }
    }

    public function save(SaveCatalogSkill $save): void
    {
        if (! $this->mayEditForm()) {
            return;
        }

        $save->handle($this->form->skill, $this->form->toData(), Auth::user());

        $this->form->reset();
        $this->reset('ignoredFiles');
        unset($this->skills);
        Flux::modal('skill-form')->close();
        Flux::toast('Habilidade salva.');
    }

    public function toggle(int $id, SetCatalogSkillActive $setActive): void
    {
        $skill = AgentSkill::query()->findOrFail($id);

        if (! $this->may('update', $skill)) {
            return;
        }

        $setActive->handle($skill, ! $skill->is_active, Auth::user());

        unset($this->skills);
        Flux::toast($skill->is_active ? 'Habilidade ativada.' : 'Habilidade desativada.');
    }

    public function delete(int $id, DeleteCatalogSkill $delete): void
    {
        $skill = AgentSkill::query()->findOrFail($id);

        if (! $this->may('delete', $skill)) {
            return;
        }

        try {
            $delete->handle($skill);
        } catch (CatalogSkillStillActive) {
            Flux::toast('Desative a habilidade antes de apagar.', variant: 'warning');

            return;
        }

        unset($this->skills);
        Flux::toast('Habilidade apagada.');
    }

    public function render(): View
    {
        return view('livewire.admin.skills');
    }

    /**
     * The skill being edited, or a new one.
     */
    private function mayEditForm(): bool
    {
        return $this->form->skill === null ? $this->may('create', AgentSkill::class) : $this->may('update', $this->form->skill);
    }

    private function may(string $ability, AgentSkill|string $arguments): bool
    {
        try {
            $this->authorize($ability, $arguments);
        } catch (AuthorizationException) {
            Flux::toast('Sem permissão.', variant: 'danger');

            return false;
        }

        return true;
    }
}
