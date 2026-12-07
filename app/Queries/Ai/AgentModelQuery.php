<?php

declare(strict_types=1);

namespace App\Queries\Ai;

use App\Enums\AgentModelRole;
use App\Models\AiModel;
use App\Models\AiSettings;

/**
 * The model configured for a role, with its provider (ADR 0009). Without an autofix model of its
 * own, the last repair attempt runs on the code model. Null when nothing is configured.
 */
final readonly class AgentModelQuery
{
    public function handle(AgentModelRole $role): ?AiModel
    {
        $settings = AiSettings::query()->first();
        $id = $settings?->modelIdFor($role) ?? $settings?->modelIdFor(AgentModelRole::Code);

        return $id === null ? null : AiModel::query()->with('provider')->find($id);
    }
}
