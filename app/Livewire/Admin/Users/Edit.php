<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Users;

use App\Actions\Admin\UpdateUserAccess;
use App\Exceptions\Admin\ActorIsNotAdmin;
use App\Exceptions\Admin\CannotRemoveOwnAdmin;
use App\Livewire\Forms\UserAccessForm;
use App\Models\Group;
use App\Models\User;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

final class Edit extends Component
{
    public UserAccessForm $form;

    /**
     * Livewire updates skip the route middleware: check on every request.
     */
    public function boot(): void
    {
        $this->authorize('admin');
    }

    /**
     * @return Collection<int, Group>
     */
    #[Computed]
    public function groups(): Collection
    {
        return Group::query()->orderBy('name')->get(['id', 'name']);
    }

    #[On('users::edit')]
    public function onShow(int $id): void
    {
        if (! Auth::user()->can('admin')) {
            return;
        }

        $this->resetValidation();
        $this->form->fillFrom(User::query()->findOrFail($id));
        Flux::modal('users-edit')->show();
    }

    public function save(): void
    {
        try {
            $this->authorize('admin');
        } catch (AuthorizationException) {
            Flux::toast('Sem permissão.', variant: 'danger');

            return;
        }

        if ($this->form->user === null) {
            return;
        }

        $data = $this->form->validate();

        try {
            app(UpdateUserAccess::class)->handle(
                $this->form->user,
                Auth::user(),
                isAdmin: (bool) $data['is_admin'],
                canCreateProjects: (bool) $data['can_create_projects'],
                dailyTokenLimit: $data['daily_token_limit'] === null ? null : (int) $data['daily_token_limit'],
                groupIds: array_map(intval(...), $data['group_ids'] ?? []),
            );
        } catch (ActorIsNotAdmin) {
            Flux::toast('Sem permissão.', variant: 'danger');

            return;
        } catch (CannotRemoveOwnAdmin) {
            $this->addError('form.is_admin', 'Você não pode remover o seu próprio acesso de administrador.');

            return;
        }

        $this->dispatch('users::changed');
        Flux::modal('users-edit')->close();
        Flux::toast('Acesso atualizado.');
    }

    public function render(): View
    {
        return view('livewire.admin.users.edit');
    }
}
