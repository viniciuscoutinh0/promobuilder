<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\Message;

/**
 * Fails answers stuck in pending/running after their job died without calling failed()
 * (worker killed, host restart). Otherwise the project refuses every new prompt.
 */
final readonly class FailStaleGenerations
{
    public function __construct(private FailGeneration $failGeneration) {}

    public function handle(int $olderThanMinutes): int
    {
        $stale = Message::query()
            ->where('role', MessageRole::Assistant->value)
            ->whereIn('status', [MessageStatus::Pending->value, MessageStatus::Running->value])
            ->where('updated_at', '<', now()->subMinutes($olderThanMinutes))
            ->get();

        foreach ($stale as $answer) {
            $this->failGeneration->handle($answer, 'Generation timed out without finishing.');
        }

        return $stale->count();
    }
}
