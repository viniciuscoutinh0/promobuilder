<?php

declare(strict_types=1);

namespace App\Data\Admin;

use App\Enums\MessageStatus;
use App\Enums\TurnKind;
use Carbon\CarbonInterface;

/**
 * A turn of a chat, for the admin's analysis: an answer of the agent, the request it answers and
 * what it spent. Cost in USD at the current price of the model; null when the model has no price.
 * Nakanos as charged to the person who asked; null when it charged none.
 */
final readonly class ChatTurnData
{
    public function __construct(
        public int $id,
        public int $projectId,
        public string $projectName,
        public string $projectSlug,
        public bool $projectDeleted,
        public ?int $requestId,
        public ?string $request,
        public ?string $userName,
        public TurnKind $kind,
        public int $autofixAttempt,
        public MessageStatus $status,
        public ?string $model,
        public ?string $providerName,
        public int $inputTokens,
        public int $outputTokens,
        public ?int $cacheReadTokens,
        public ?int $cacheWriteTokens,
        public ?int $reasoningTokens,
        public ?int $steps,
        public ?int $toolCalls,
        public ?float $cost,
        public ?int $nakanos,
        public CarbonInterface $createdAt,
    ) {}

    /**
     * "Correção 2" for the second repair attempt.
     */
    public function kindLabel(): string
    {
        return $this->kind === TurnKind::Fix && $this->autofixAttempt > 0
            ? "{$this->kind->label()} {$this->autofixAttempt}"
            : $this->kind->label();
    }
}
