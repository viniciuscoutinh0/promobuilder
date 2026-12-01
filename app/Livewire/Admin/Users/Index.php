<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Users;

use App\Models\User;
use App\Queries\Admin\UsersForAdminQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Usuários')]
final class Index extends Component
{
    use WithPagination;

    /** @var array{search: string} */
    #[Url]
    public array $filters = ['search' => ''];

    /**
     * Livewire updates skip the route middleware: check on every request, not only in mount().
     */
    public function boot(): void
    {
        $this->authorize('admin');
    }

    public function updated(string $property): void
    {
        if (str_starts_with($property, 'filters')) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        return app(UsersForAdminQuery::class)->handle((string) ($this->filters['search'] ?? ''));
    }

    #[On('users::changed')]
    public function refreshList(): void
    {
        unset($this->users);
    }

    public function render(): View
    {
        return view('livewire.admin.users.index');
    }
}
