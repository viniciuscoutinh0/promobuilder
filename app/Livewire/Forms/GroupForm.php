<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Models\Group;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Form;

final class GroupForm extends Form
{
    #[Locked]
    public ?Group $group = null;

    public string $name = '';

    public bool $can_create_projects = false;

    /** @var list<int> */
    public array $user_ids = [];

    public function fillFrom(Group $group): void
    {
        $this->group = $group;
        $this->name = $group->name;
        $this->can_create_projects = $group->can_create_projects;
        $this->user_ids = $group->users()->pluck('users.id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('groups', 'name')->ignore($this->group?->id)],
            'can_create_projects' => ['boolean'],
            'user_ids' => ['array'],
            'user_ids.*' => ['integer', 'exists:users,id'],
        ];
    }
}
