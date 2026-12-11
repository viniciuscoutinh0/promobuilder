<?php

declare(strict_types=1);

namespace App\Queries\Assessments;

use App\Enums\AgentModelRole;
use App\Services\Ai\AgentModels;

/**
 * Whether the AI assessment can run: it needs a model and the YouTube key. Without them it is hidden.
 */
final readonly class AssessmentsAvailableQuery
{
    public function __construct(private AgentModels $agentModels) {}

    public function handle(): bool
    {
        return filled(config('services.youtube.key')) && $this->agentModels->configured(AgentModelRole::Onboarding);
    }
}
