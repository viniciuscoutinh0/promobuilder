<?php

declare(strict_types=1);

namespace App\Data\Chat;

use App\Enums\MessageStatus;

/**
 * The progress of an agent answer as GenerationUpdated broadcasts it and the chat receives it.
 */
final readonly class GenerationUpdateData
{
    public function __construct(
        public int $messageId,
        public MessageStatus $status,
        public string $content,
        public ?string $activity = null,
    ) {}

    /**
     * @param  array{message_id: int, status: string, content: string, activity?: ?string}  $payload
     */
    public static function fromPayload(array $payload): self
    {
        return new self((int) $payload['message_id'], MessageStatus::from($payload['status']), (string) $payload['content'], $payload['activity'] ?? null);
    }

    /**
     * @return array{message_id: int, status: string, content: string, activity: ?string}
     */
    public function toPayload(): array
    {
        return ['message_id' => $this->messageId, 'status' => $this->status->value, 'content' => $this->content, 'activity' => $this->activity];
    }
}
