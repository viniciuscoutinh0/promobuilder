<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Actions\Nakanos\SaveNakanoSettings;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\NakanoSettings;
use App\Models\NakanoTransaction;
use App\Models\User;
use App\Queries\Nakanos\NakanoTransactionsQuery;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The nakano settings and every movement of nakanos (ADR 0010).
 */
#[Title('Nakanos')]
final class Nakanos extends Component
{
    use AuthorizesAdmin;
    use WithPagination;

    /** Typed as text, so it takes 1.500 as the page shows it (Postel's Law). */
    public string $initial = '';

    /** @var array{user: string} */
    #[Url]
    public array $filters = ['user' => ''];

    public function mount(): void
    {
        $this->initial = (string) NakanoSettings::current()->initial_nakanos;
    }

    public function updated(string $property): void
    {
        if (str_starts_with($property, 'filters')) {
            $this->resetPage();
        }
    }

    public function saveSettings(): void
    {
        $this->initial = (string) preg_replace('/[\s.]/', '', $this->initial);
        $data = $this->validate(['initial' => ['required', 'integer', 'between:0,1000000000']]);

        app(SaveNakanoSettings::class)->handle((int) $data['initial'], Auth::user());

        Flux::toast('Saldo inicial salvo.');
    }

    /**
     * @return LengthAwarePaginator<int, NakanoTransaction>
     */
    #[Computed]
    public function transactions(): LengthAwarePaginator
    {
        return app(NakanoTransactionsQuery::class)->handle($this->user()?->id);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function users(): Collection
    {
        return User::query()->orderBy('name')->get(['id', 'name']);
    }

    public function render(): View
    {
        return view('livewire.admin.nakanos', [
            'listHeading' => $this->user()?->name ?? 'Todas as pessoas',
        ]);
    }

    private function user(): ?User
    {
        $id = $this->filters['user'] ?? '';

        return is_string($id) && ctype_digit($id) ? $this->users->firstWhere('id', (int) $id) : null;
    }
}
