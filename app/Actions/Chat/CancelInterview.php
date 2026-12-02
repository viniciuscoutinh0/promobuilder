<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Enums\MessageStatus;
use App\Models\Message;

/**
 * Closes the open round of questions without building anything or writing a spec
 * (docs/design.md, "Cancelar respostas e aprovar a spec").
 */
final readonly class CancelInterview
{
    public function handle(Message $round): void
    {
        if ($round->questions !== null && $round->status === MessageStatus::Completed) {
            $round->update(['status' => MessageStatus::Cancelled]);
        }
    }
}
