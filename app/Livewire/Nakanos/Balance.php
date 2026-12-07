<?php

declare(strict_types=1);

namespace App\Livewire\Nakanos;

use App\Models\NakanoTransaction;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The person's nakanos in a modal, opened from the menu: the balance and the latest movements (ADR 0010).
 */
final class Balance extends Component
{
    private const int LATEST = 8;

    /**
     * Read fresh: an answer that just ended may have spent some.
     */
    #[Computed]
    public function nakanos(): int
    {
        return (int) User::query()->whereKey(Auth::id())->value('nakanos');
    }

    /**
     * @return Collection<int, NakanoTransaction>
     */
    #[Computed]
    public function latest(): Collection
    {
        return NakanoTransaction::query()
            ->with(['message:id,project_id', 'message.project:id,name'])
            ->where('user_id', Auth::id())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::LATEST)
            ->get()
            ->toBase();
    }

    #[On('nakanos-changed')]
    public function refresh(): void
    {
        unset($this->nakanos, $this->latest);
    }

    public function render(): View
    {
        return view('livewire.nakanos.balance');
    }
}
