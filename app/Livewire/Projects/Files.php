<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Files\DeleteProjectFile;
use App\Livewire\Concerns\StoresProjectUploads;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Queries\Files\ProjectFilesQuery;
use App\Rules\ProjectFileUpload;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The Arquivos tab of a project (docs/design.md, "Arquivos do projeto"): list, upload, download, delete.
 */
final class Files extends Component
{
    use StoresProjectUploads;
    use WithFileUploads;

    #[Locked]
    public Project $project;

    /**
     * Files picked in the panel, kept as soon as they finish uploading.
     *
     * @var list<TemporaryUploadedFile>
     */
    public array $uploads = [];

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;
    }

    /**
     * @return Collection<int, ProjectFile>
     */
    #[Computed]
    public function files(): Collection
    {
        return app(ProjectFilesQuery::class)->handle($this->project);
    }

    /**
     * Files attached in the chat land in this list too.
     */
    #[On('project-files::changed')]
    public function refreshFiles(): void
    {
        unset($this->files);
    }

    #[Computed]
    public function canEdit(): bool
    {
        return Auth::user()->can('update', $this->project);
    }

    public function updatedUploads(): void
    {
        if (! $this->canEditNow()) {
            $this->uploads = [];

            return;
        }

        $this->validate(['uploads.*' => ProjectFileUpload::rules()]);

        $this->storeUploads($this->project, $this->uploads);
        $this->uploads = [];
        unset($this->files);
    }

    public function delete(int $fileId): void
    {
        $file = $this->project->files()->find($fileId);

        if ($file === null || ! $this->canEditNow()) {
            return;
        }

        app(DeleteProjectFile::class)->handle($file);
        unset($this->files);
        $this->dispatch('project-files::changed');
    }

    public function render(): View
    {
        return view('livewire.projects.files');
    }

    private function canEditNow(): bool
    {
        try {
            $this->authorize('update', $this->project);
        } catch (AuthorizationException) {
            Flux::toast('Você só pode visualizar este projeto.', variant: 'danger');

            return false;
        }

        return true;
    }
}
