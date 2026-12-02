<?php

declare(strict_types=1);

namespace App\Queries\Chat;

use App\Enums\SpecDraftState;
use App\Models\Message;
use App\Models\Project;

/**
 * The spec draft of the planning mode waiting for the person's decision, if any (ADR 0006).
 */
final readonly class PendingSpecDraftQuery
{
    public function handle(Project $project): ?Message
    {
        return $project->messages()
            ->where('spec_state', SpecDraftState::Pending->value)
            ->latest('id')
            ->first();
    }
}
