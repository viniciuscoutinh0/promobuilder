<?php

declare(strict_types=1);

namespace App\Livewire\Navigation;

use App\Models\Project;
use App\Queries\Admin\PendingGrantsCountQuery;
use App\Queries\Projects\ProjectLinksForUserQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The app navigation (docs/design.md, "Layout inspirado no Lovable"): new, search (Ctrl K),
 * projects, recent projects and the admin section with the pending access requests.
 */
final class Sidebar extends Component
{
    /**
     * The project page starts with the sidebar collapsed, without touching the saved preference.
     */
    #[Locked]
    public bool $compact = false;

    /**
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projects(): Collection
    {
        return app(ProjectLinksForUserQuery::class)->handle(Auth::user());
    }

    #[Computed]
    public function pendingGrants(): int
    {
        return Gate::allows('admin') ? app(PendingGrantsCountQuery::class)->handle() : 0;
    }

    public function render(): View
    {
        return view('livewire.navigation.sidebar');
    }
}
