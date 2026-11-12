<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Actions\Admin\DeleteGroup;
use App\Actions\Admin\SaveGroup;
use App\Livewire\Forms\GroupForm;
use App\Models\Group;
use App\Models\User;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Single component: the group list has no pagination or filters (see the Livewire rule).
 */
#[Title('Grupos')]
final class Groups extends Component
{
    public GroupForm $form;

    /**
     * The member picker (every user) is loaded only after the form was opened once.
     */
    public bool $formOpened = false;

    /**
     * Livewire updates skip the route middleware: check on every request, not only in mount().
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
        return Group::query()->withCount('users')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function users(): Collection
    {
        if (! $this->formOpened) {
            return new Collection;
        }

        return User::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'email']);
    }

    public function create(): void
    {
        if (! $this->allowed()) {
            return;
        }

        $this->form->reset();
        $this->resetValidation();
        $this->formOpened = true;
        Flux::modal('groups-form')->show();
    }

    public function edit(int $id): void
    {
        if (! $this->allowed()) {
            return;
        }

        $this->resetValidation();
        $this->form->fillFrom(Group::query()->findOrFail($id));
        $this->formOpened = true;
        Flux::modal('groups-form')->show();
    }

    public function save(): void
    {
        if (! $this->allowed()) {
            return;
        }

        $data = $this->form->validate();

        app(SaveGroup::class)->handle(
            $this->form->group,
            $data['name'],
            (bool) $data['can_create_projects'],
            array_map(intval(...), $data['user_ids'] ?? []),
        );

        $this->form->reset();
        unset($this->groups);
        Flux::modal('groups-form')->close();
        Flux::toast('Grupo salvo.');
    }

    public function delete(int $id): void
    {
        if (! $this->allowed()) {
            return;
        }

        app(DeleteGroup::class)->handle(Group::query()->findOrFail($id));

        unset($this->groups);
        Flux::toast('Grupo removido.');
    }

    public function render(): View
    {
        return view('livewire.admin.groups');
    }

    private function allowed(): bool
    {
        try {
            $this->authorize('admin');
        } catch (AuthorizationException) {
            Flux::toast('Sem permissão.', variant: 'danger');

            return false;
        }

        return true;
    }
}
