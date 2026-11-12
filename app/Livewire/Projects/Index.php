<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Chat\SendMessage;
use App\Actions\Projects\CreateProject;
use App\Livewire\Forms\ProjectForm;
use App\Models\Project;
use App\Queries\Projects\ProjectsForUserQuery;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Projetos')]
final class Index extends Component
{
    public ProjectForm $form;

    /**
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projects(): Collection
    {
        return app(ProjectsForUserQuery::class)->handle(Auth::user());
    }

    #[Computed]
    public function canCreate(): bool
    {
        return Auth::user()->can('create', Project::class);
    }

    public function create(): void
    {
        try {
            $this->authorize('create', Project::class);
        } catch (AuthorizationException) {
            Flux::toast('Você ainda não tem permissão para criar projetos. Peça ao administrador.', variant: 'danger');

            return;
        }

        $data = $this->form->validate();

        $project = app(CreateProject::class)->handle(Auth::user(), $data['name']);

        if (trim($data['prompt'] ?? '') !== '') {
            app(SendMessage::class)->handle($project, Auth::user(), trim($data['prompt']));
        }

        $this->redirectRoute('projects.show', $project, navigate: true);
    }

    public function render(): View
    {
        return view('livewire.projects.index');
    }
}
