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

    /** Typed as text: the list shows 100.000, so the field takes dots and spaces too (Postel's Law). */
    public int|string|null $daily_token_limit = null;

    /** @var list<int> */
    public array $group_ids = [];

    public function fillFrom(User $user): void
    {
        $this->user = $user;
        $this->is_admin = $user->is_admin;
        $this->can_create_projects = $user->can_create_projects;
        $this->daily_token_limit = $user->daily_token_limit === null ? null : (string) $user->daily_token_limit;
        $this->group_ids = $user->groups()->pluck('groups.id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function validate($rules = null, $messages = [], $attributes = []): array
    {
        $limit = preg_replace('/[\s.]/', '', (string) $this->daily_token_limit);
        $this->daily_token_limit = $limit === '' ? null : $limit;

        return parent::validate($rules, $messages, $attributes);
    }

    /**
     * @return array<string, list<string>>
     */
    protected function rules(): array
    {
        return [
            'is_admin' => ['boolean'],
            'can_create_projects' => ['boolean'],
            'daily_token_limit' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'group_ids' => ['array'],
            'group_ids.*' => ['integer', 'exists:groups,id'],
        ];
    }
}
