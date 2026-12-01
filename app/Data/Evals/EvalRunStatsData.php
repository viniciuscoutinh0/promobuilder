<?php

declare(strict_types=1);

namespace App\Data\Evals;

/**
 * What the agent did in one eval project: versions, builds, auto-fixes, model steps and tokens.
 */
final readonly class EvalRunStatsData
{
    public function __construct(
        public int $chatVersions,
        public int $firstTryBuilds,
        public bool $finalBuildOk,
        public int $autofixAttempts,
        public int $typeErrorBuilds,
        public int $failedAnswers,
        public int $inputTokens,
        public int $outputTokens,
        public int $steps = 0,
        public int $toolCalls = 0,
        public int $cachedInputTokens = 0,
    ) {}
}
