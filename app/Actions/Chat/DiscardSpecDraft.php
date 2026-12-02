<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Enums\SpecDraftState;
use App\Models\Message;

/**
 * Drops a pending spec draft: the project and its SPEC.md stay as they were (ADR 0006).
 */
final readonly class DiscardSpecDraft
{
    public function handle(Message $draft): void
    {
        if ($draft->spec_state === SpecDraftState::Pending) {
            $draft->update(['spec_state' => SpecDraftState::Discarded]);
        }
    }
}
