<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Projects\RenameProject;
use App\Actions\Versions\RestoreVersion;
use App\Data\Chat\GenerationUpdateData;
use App\Events\GenerationUpdated;
use App\Events\VersionUpdated;
use App\Livewire\Concerns\AuthorizesProject;
use App\Livewire\Concerns\ToastsChatRefusals;
use App\Models\Project;
use App\Models\Version;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The top of a project's page: its name (renamed here), the data access and the versions to restore.
 */
final class Header extends Component
{
    use AuthorizesProject;
    use ToastsChatRefusals;

    #[Locked]
    public Project $project;

    /**
     * The name typed in the rename modal.
     */
    public string $newName = '';

    public function mount(Project $project): void
    {
        $this->project = $project;
        $this->newName = $project->name;
    }

    #[Computed]
    public function canEdit(): bool
    {
        return Auth::user()->can('update', $this->project);
    }

    /**
     * The project name named from the first request is often only a start: people rename it here.
     * The slug, and so the project's address, stays.
     */
    public function rename(): void
    {
        if (! $this->allowed('update')) {
            return;
        }

        $this->newName = trim($this->newName);
        $this->validate(['newName' => 'required|string|max:80']);

        app(RenameProject::class)->handle($this->project, $this->newName);
        Flux::modal('project-rename')->close();
    }

    /**
     * @return Collection<int, Version>
     */
    #[Computed]
    public function versions(): Collection
    {
        return $this->project->versions()->latest('number')->limit(50)->get();
    }

    public function restore(int $versionId): void
    {
        if (! $this->allowed('update')) {
            return;
        }

        $version = $this->project->versions()->findOrFail($versionId);
        $restored = $this->orToastRefusal(fn (): Version => app(RestoreVersion::class)->handle($version, Auth::user()));

        if ($restored !== null) {
            unset($this->versions);
            Flux::toast("Versão {$version->number} restaurada como versão {$restored->number}.");
        }
    }

    /**
     * A finished answer may have recorded a version.
     *
     * @param  array{message_id: int, status: string, content: string, activity?: ?string}  $payload
     */
    #[On(GenerationUpdated::ON)]
    public function onGenerationUpdated(array $payload): void
    {
        if (GenerationUpdateData::fromPayload($payload)->status->isFinal()) {
            $this->onVersionUpdated();
        }
    }

    #[On(VersionUpdated::ON)]
    public function onVersionUpdated(): void
    {
        $this->project->refresh();
        unset($this->versions);
    }

    public function render(): View
    {
        return view('livewire.projects.header');
    }
}
