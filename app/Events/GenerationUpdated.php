<?php

declare(strict_types=1);

namespace App\Events;

use App\Enums\MessageStatus;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Progress of an assistant answer, pushed to everyone watching the project.
 */
final class GenerationUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly int $projectId,
        public readonly int $messageId,
        public readonly MessageStatus $status,
        public readonly string $content,
        public readonly ?string $activity = null,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("projects.{$this->projectId}");
    }

    public function broadcastAs(): string
    {
        return 'generation.updated';
    }

    /**
     * @return array{message_id: int, status: string, content: string, activity: ?string}
     */
    public function broadcastWith(): array
    {
        return [
            'message_id' => $this->messageId,
            'status' => $this->status->value,
            'content' => $this->content,
            'activity' => $this->activity,
        ];
    }
}
