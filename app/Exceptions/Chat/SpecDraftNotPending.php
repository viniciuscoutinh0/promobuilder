<?php

declare(strict_types=1);

namespace App\Exceptions\Chat;

use App\Models\Message;

/**
 * The spec draft was already approved, discarded or replaced (ADR 0006).
 */
final class SpecDraftNotPending extends ChatException
{
    public static function for(Message $draft): self
    {
        return new self("Spec draft [{$draft->id}] is no longer pending.");
    }

    public function notice(): string
    {
        return 'Este rascunho já foi decidido.';
    }
}
