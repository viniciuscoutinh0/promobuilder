<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Projects\DeleteProject;
use App\Enums\ProjectScope;
use App\Livewire\Concerns\ToastsChatRefusals;
use App\Models\Project;
use App\Queries\Projects\ProjectsForUserQuery;
use App\Services\Files\ProjectThumbnails;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Projetos')]
final class Index extends Component
{
    use ToastsChatRefusals;

    private const array DEFAULT_FILTERS = ['search' => '', 'scope' => ProjectScope::All->value];

    /**
     * @var array{search: string, scope: string}
     */
    #[Url(except: self::DEFAULT_FILTERS)]
    public array $filters = self::DEFAULT_FILTERS;

    /**
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projects(): Collection
    {
        return app(ProjectsForUserQuery::class)->handle(
            Auth::user(),
            (string) ($this->filters['search'] ?? ''),
            ProjectScope::tryFrom((string) ($this->filters['scope'] ?? '')) ?? ProjectScope::All,
        );
    }

    /**
     * When each card's photo was taken, by project id; a project without one is missing.
     *
     * @return array<int, int>
     */
    #[Computed]
    public function photos(): array
    {
        $thumbnails = app(ProjectThumbnails::class);

        return $this->projects->mapWithKeys(fn (Project $project): array => [$project->id => $thumbnails->takenAt($project)])->filter()->all();
    }

    #[Computed]
    public function canCreate(): bool
    {
        return Auth::user()->can('create', Project::class);
    }

    #[Computed]
    public function filtered(): bool
    {
        return $this->filters != self::DEFAULT_FILTERS;
    }

    public function delete(int $projectId): void
    {
        try {
            $project = Project::query()->visibleTo(Auth::user())->findOrFail($projectId);
            $this->authorize('delete', $project);
        } catch (ModelNotFoundException) {
            // Deleted meanwhile in another tab: the list below comes without it.
            Flux::toast('Este projeto não existe mais.', variant: 'warning');

            return;
        } catch (AuthorizationException) {
            Flux::toast('Só o dono pode excluir o projeto.', variant: 'danger');

            return;
        }

        $deleted = $this->orToastRefusal(function () use ($project): bool {
            app(DeleteProject::class)->handle($project, Auth::user());

            return true;
        });

        if ($deleted) {
            unset($this->projects, $this->photos);
            $this->dispatch('project::changed');
            Flux::toast('Projeto excluído.');
        }
    }

    public function clearFilters(): void
    {
        $this->reset('filters');
        unset($this->projects, $this->photos, $this->filtered);
    }

    public function render(): View
    {
        return view('livewire.projects.index', ['scopes' => ProjectScope::cases()]);
    }
}
