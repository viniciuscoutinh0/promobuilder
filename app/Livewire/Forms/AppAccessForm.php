<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Enums\AppAccess;
use App\Models\Project;
use Illuminate\Validation\Rule;
use Livewire\Form;

final class AppAccessForm extends Form
{
    public string $access = 'restricted';

    /** @var list<int> */
    public array $user_ids = [];

    /** @var list<int> */
    public array $group_ids = [];

    /**
     * @param  bool  $withLists  Only the owner sees who was chosen.
     */
    public function fillFrom(Project $project, bool $withLists): void
    {
        $this->access = $project->app_access->value;

        if (! $withLists) {
            $this->user_ids = [];
            $this->group_ids = [];

            return;
        }

        $this->user_ids = $project->appUsers()->pluck('users.id')->map(fn (mixed $id): int => (int) $id)->all();
        $this->group_ids = $project->appGroups()->pluck('groups.id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'access' => ['required', Rule::enum(AppAccess::class)],
            'user_ids' => ['array'],
            'user_ids.*' => ['integer', 'exists:users,id'],
            'group_ids' => ['array'],
            'group_ids.*' => ['integer', 'exists:groups,id'],
        ];
    }
}
