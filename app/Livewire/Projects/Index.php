<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Enums\ProjectScope;
use App\Models\Project;
use App\Queries\Projects\ProjectsForUserQuery;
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
    /**
     * @var array{search: string, scope: string}
     */
    #[Url(except: ['search' => '', 'scope' => 'all'])]
    public array $filters = ['search' => '', 'scope' => 'all'];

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

    #[Computed]
    public function canCreate(): bool
    {
        return Auth::user()->can('create', Project::class);
    }

    #[Computed]
    public function filtered(): bool
    {
        return ($this->filters['search'] ?? '') !== '' || ($this->filters['scope'] ?? 'all') !== ProjectScope::All->value;
    }

    public function clearFilters(): void
    {
        $this->reset('filters');
        unset($this->projects, $this->filtered);
    }

    public function render(): View
    {
        return view('livewire.projects.index', ['scopes' => ProjectScope::cases()]);
    }
}
