<?php

declare(strict_types=1);

namespace App\Queries\Skills;

use App\Models\AgentSkill;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Active catalog skills a person may use: open to everyone, or to one of their groups. Admins see all (ADR 0008).
 */
final readonly class VisibleCatalogSkillsQuery
{
    /**
     * @return Collection<int, AgentSkill>
     */
    public function handle(User $user): Collection
    {
        return AgentSkill::query()
            ->where('is_active', true)
            ->unless($user->is_admin, fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->whereDoesntHave('groups')
                ->orWhereHas('groups', fn (Builder $groups) => $groups->whereIn('groups.id', $user->groups()->select('groups.id')))))
            ->with('creator:id,name')
            ->orderBy('title')
            ->get();
    }
}
