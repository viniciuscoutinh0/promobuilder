<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Users;

use App\Actions\Nakanos\RecordNakanoTransaction;
use App\Enums\NakanoTransactionKind;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Livewire\Concerns\ReadsTypedNumbers;
use App\Models\NakanoTransaction;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Adds nakanos to a person's balance, or removes them (ADR 0010).
 */
final class AdjustNakanos extends Component
{
    use AuthorizesAdmin;
    use ReadsTypedNumbers;

    #[Locked]
    public ?int $userId = null;

    public string $amount = '';

    /** Whether the amount is added or removed: a sign typed in the amount is easy to miss (Mental Model). */
    public string $direction = 'add';

    public string $reason = '';

    #[Computed]
    public function user(): ?User
    {
        return $this->userId === null ? null : User::query()->find($this->userId, ['id', 'name', 'nakanos']);
    }

    #[On('users::adjust-nakanos')]
    public function onShow(int $id): void
    {
        $this->resetValidation();
        $this->reset('amount', 'reason', 'direction');
        $this->userId = User::query()->findOrFail($id)->id;
        unset($this->user);
        Flux::modal('users-adjust-nakanos')->show();
    }

    public function save(): void
    {
        $user = $this->user;

        if ($user === null) {
            return;
        }

        $this->amount = $this->withoutThousands($this->amount);
        $data = $this->validate([
            'direction' => ['required', 'in:add,remove'],
            'amount' => ['required', 'integer', 'between:1,'.NakanoTransaction::MAX_AMOUNT],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        app(RecordNakanoTransaction::class)->handle($user, $data['direction'] === 'remove' ? -(int) $data['amount'] : (int) $data['amount'], NakanoTransactionKind::TopUp, createdBy: Auth::user(), reason: filled($data['reason']) ? trim((string) $data['reason']) : null);

        $this->dispatch('users::changed');
        Flux::modal('users-adjust-nakanos')->close();
        Flux::toast('Nakanos atualizados.');
    }

    public function render(): View
    {
        return view('livewire.admin.users.adjust-nakanos');
    }
}
