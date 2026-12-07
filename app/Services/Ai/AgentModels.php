<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Data\Ai\AgentModelData;
use App\Enums\AgentModelRole;
use App\Exceptions\Ai\AiNotConfigured;
use App\Queries\Ai\AgentModelQuery;

/**
 * The model to call for a role, read from the database at each call (ADR 0009).
 */
final readonly class AgentModels
{
    public function __construct(private AgentModelQuery $query, private AiProviders $providers) {}

    /**
     * @throws AiNotConfigured
     */
    public function for(AgentModelRole $role): AgentModelData
    {
        $model = $this->query->handle($role) ?? throw AiNotConfigured::for($role);

        return $this->providers->register($model);
    }

    public function configured(AgentModelRole $role): bool
    {
        return $this->query->handle($role) !== null;
    }
}
