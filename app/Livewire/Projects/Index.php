<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Enums\ProjectScope;
use App\Models\Project;
use App\Queries\Projects\ProjectsForUserQuery;
use App\Services\Files\ProjectThumbnails;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Projetos')]
final class Index extends Component
{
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
