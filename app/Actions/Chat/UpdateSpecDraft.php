<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Enums\SpecDraftState;
use App\Models\Message;

/**
 * The person edits a pending spec draft before approving it. Only the draft changes (ADR 0006).
 */
final readonly class UpdateSpecDraft
{
    public function handle(Message $draft, string $spec): void
    {
        if ($draft->spec_state === SpecDraftState::Pending) {
            $draft->update(['spec_draft' => $spec]);
        }
    }
}
