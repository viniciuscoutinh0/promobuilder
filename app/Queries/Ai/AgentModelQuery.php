<?php

declare(strict_types=1);

namespace App\Queries\Ai;

use App\Enums\AgentModelRole;
use App\Models\AiModel;
use App\Models\AiSettings;

/**
 * The model configured for a role, or for its fallback role, with its provider (ADR 0009). Null
 * when nothing is configured.
 */
final readonly class AgentModelQuery
{
    public function handle(AgentModelRole $role): ?AiModel
    {
        $id = AiSettings::current()->modelIdFor($role);

        if ($id === null) {
            return $role->fallback() === null ? null : $this->handle($role->fallback());
        }

        return AiModel::query()->with('provider')->find($id);
    }
}
