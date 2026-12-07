<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Users;

use App\Actions\Nakanos\RecordNakanoTransaction;
use App\Enums\NakanoTransactionKind;
use App\Livewire\Concerns\AuthorizesAdmin;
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

    #[Locked]
    public ?int $userId = null;

    /** Typed as text: the list shows 1.000, so the field takes dots and spaces too (Postel's Law). */
    public string $amount = '';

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
        $this->reset('amount', 'reason');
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

        $this->amount = (string) preg_replace('/[\s.]/', '', $this->amount);
        $data = $this->validate([
            'amount' => ['required', 'integer', 'not_in:0', 'between:-1000000000,1000000000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        app(RecordNakanoTransaction::class)->handle($user, (int) $data['amount'], NakanoTransactionKind::TopUp, createdBy: Auth::user(), reason: filled($data['reason']) ? trim((string) $data['reason']) : null);

        $this->dispatch('users::changed');
        Flux::modal('users-adjust-nakanos')->close();
        Flux::toast('Nakanos atualizados.');
    }

    public function render(): View
    {
        return view('livewire.admin.users.adjust-nakanos');
    }
}
