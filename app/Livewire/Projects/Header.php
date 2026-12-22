<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Projects\DeleteProject;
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

final class Header extends Component
{
    use AuthorizesProject;
    use ToastsChatRefusals;

    #[Locked]
    public Project $project;

    public string $newName = '';

    public function mount(Project $project): void
    {
        $this->project = $project;
        $this->newName = $project->name;
    }

    /**
     * The project name named from the first request is often only a start: people rename it here.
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

    public function delete(): void
    {
        if (! $this->allowed('delete', 'Só o dono pode excluir o projeto.')) {
            return;
        }

        $deleted = $this->orToastRefusal(function (): bool {
            app(DeleteProject::class)->handle($this->project, Auth::user());

            return true;
        });

        if ($deleted) {
            Flux::toast('Projeto excluído.');
            $this->redirectRoute('projects.index', navigate: true);
        }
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
