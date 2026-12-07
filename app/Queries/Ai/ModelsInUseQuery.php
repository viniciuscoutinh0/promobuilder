<?php

declare(strict_types=1);

namespace App\Queries\Ai;

use App\Enums\AgentModelRole;
use App\Models\AiSettings;

/**
 * Ids of the models some role points at.
 */
final readonly class ModelsInUseQuery
{
    /**
     * @return list<int>
     */
    public function handle(): array
    {
        $settings = AiSettings::query()->first();

        return $settings === null ? [] : array_values(array_unique(array_filter(array_map(
            fn (AgentModelRole $role): ?int => $settings->modelIdFor($role),
            AgentModelRole::cases(),
        ))));
    }
}
