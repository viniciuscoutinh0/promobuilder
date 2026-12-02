<?php

declare(strict_types=1);

namespace App\Queries\Chat;

use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Models\Message;

/**
 * The last request a person sent before a message, optionally of one kind: the request an answer
 * answers, or the typed request an interview started from.
 */
final readonly class PreviousRequestQuery
{
    public function handle(Message $message, ?MessageKind $kind = null): ?Message
    {
        return Message::query()
            ->where('project_id', $message->project_id)
            ->where('id', '<', $message->id)
            ->where('role', MessageRole::User->value)
            ->when($kind !== null, fn ($query) => $query->where('kind', $kind->value))
            ->latest('id')
            ->first();
    }
}
