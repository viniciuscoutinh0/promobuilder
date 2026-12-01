<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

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
    #[Url(except: '')]
    public string $search = '';

    /**
     * all, mine (owned by the person) or shared (shared with them).
     */
    #[Url(except: 'all')]
    public string $scope = 'all';

    /**
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projects(): Collection
    {
        return app(ProjectsForUserQuery::class)->handle(Auth::user(), $this->search, in_array($this->scope, ['mine', 'shared'], true) ? $this->scope : 'all');
    }

    #[Computed]
    public function canCreate(): bool
    {
        return Auth::user()->can('create', Project::class);
    }

    public function render(): View
    {
        return view('livewire.projects.index');
    }
}
