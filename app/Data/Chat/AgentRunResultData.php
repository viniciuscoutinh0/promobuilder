<?php

declare(strict_types=1);

namespace App\Data\Chat;

use Laravel\Ai\Responses\Data\TextUsage;

/**
 * What a finished agent run produced, as its answer stores it.
 */
final readonly class AgentRunResultData
{
    /**
     * @param  list<array<string, mixed>>|null  $activity  Null when the run called no tool.
     * @param  list<QuestionData>|null  $questions  The round the run asked, if any.
     */
    public function __construct(
        public string $text,
        public ?array $activity,
        public string $model,
        public int $aiProviderId,
        public TextUsage $usage,
        public int $steps,
        public int $toolCalls,
        public int $cachedInputTokens,
        public bool $planning,
        public ?array $questions,
    ) {}
}
