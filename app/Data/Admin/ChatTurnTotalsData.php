<?php

declare(strict_types=1);

namespace App\Data\Admin;

/**
 * Sums over the turns the filters select. Cost in USD, over the priced answers only.
 */
final readonly class ChatTurnTotalsData
{
    /**
     * @param  list<array{provider: ?string, model: string, answers: int}>  $unpricedModels
     */
    public function __construct(
        public int $answers,
        public int $failed,
        public int $inputTokens,
        public int $cacheReadTokens,
        public int $cacheWriteTokens,
        public int $outputTokens,
        public int $reasoningTokens,
        public float $cost,
        public int $nakanos,
        public int $priced,
        public int $unpriced,
        public array $unpricedModels,
    ) {}

    /**
     * Null when no answer has a price: zero would read as free.
     */
    public function knownCost(): ?float
    {
        return $this->priced === 0 ? null : $this->cost;
    }

    public function errorRate(): ?float
    {
        return $this->answers === 0 ? null : $this->failed / $this->answers;
    }

    public function averageCost(): ?float
    {
        return $this->priced === 0 ? null : $this->cost / $this->priced;
    }
}
