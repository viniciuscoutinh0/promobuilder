<?php

declare(strict_types=1);

namespace App\Queries\Skills;

use App\Models\AgentSkill;
use Illuminate\Database\Eloquent\Collection;

/**
 * The catalog skills tagged on a request that are still active, in the order they were picked.
 */
final readonly class MessageSkillsQuery
{
    /**
     * @param  list<int>  $ids
     * @return Collection<int, AgentSkill>
     */
    public function handle(array $ids): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        $skills = AgentSkill::query()
            ->whereKey($ids)
            ->where('is_active', true)
            ->with('references:id,agent_skill_id,path')
            ->get()
            ->keyBy('id');

        return new Collection(array_values(array_filter(array_map(fn (int $id): ?AgentSkill => $skills->get($id), $ids))));
    }
}
