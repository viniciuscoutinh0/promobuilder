<?php

declare(strict_types=1);

namespace App\Livewire\Nakanos;

use App\Models\NakanoTransaction;
use App\Queries\Nakanos\NakanoTransactionsQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The person's own nakanos: the balance and every movement of it (ADR 0010).
 */
#[Title('Meus nakanos')]
final class Index extends Component
{
    use WithPagination;

    /**
     * @return LengthAwarePaginator<int, NakanoTransaction>
     */
    #[Computed]
    public function transactions(): LengthAwarePaginator
    {
        return app(NakanoTransactionsQuery::class)->handle(Auth::id());
    }

    public function render(): View
    {
        return view('livewire.nakanos.index', ['balance' => (int) Auth::user()?->nakanos]);
    }
}
