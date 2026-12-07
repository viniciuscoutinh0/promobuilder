<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Models\User;
use Livewire\Attributes\Locked;
use Livewire\Form;

final class UserAccessForm extends Form
{
    #[Locked]
    public ?User $user = null;

    public bool $is_admin = false;

    public bool $can_create_projects = false;

    /** @var list<int> */
    public array $group_ids = [];

    public function fillFrom(User $user): void
    {
        $this->user = $user;
        $this->is_admin = $user->is_admin;
        $this->can_create_projects = $user->can_create_projects;
        $this->group_ids = $user->groups()->pluck('groups.id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * @return array<string, list<string>>
     */
    protected function rules(): array
    {
        return [
            'is_admin' => ['boolean'],
            'can_create_projects' => ['boolean'],
            'group_ids' => ['array'],
            'group_ids.*' => ['integer', 'exists:groups,id'],
        ];
    }
}
