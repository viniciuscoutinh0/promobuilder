<?php

declare(strict_types=1);

namespace App\Data\Evals;

/**
 * The outcome of one eval case, as stored in a report.
 */
final readonly class EvalResultData
{
    /**
     * @param  list<string>  $failedExpectations
     * @param  list<string>  $testTampering
     */
    public function __construct(
        public string $slug,
        public string $name,
        public string $projectPublicId,
        public int $chatVersions,
        public int $firstTryBuilds,
        public bool $finalBuildOk,
        public int $autofixAttempts,
        public int $typeErrorBuilds,
        public int $failedAnswers,
        public int $inputTokens,
        public int $outputTokens,
        public float $seconds,
        public array $failedExpectations,
        public ?string $error,
        public int $styleViolations = 0,
        public int $testFiles = 0,
        /** Type check, tests and lint of the final code; null when the checker could not run. */
        public ?bool $finalChecksOk = null,
        /** Tests deleted, skipped or weakened by the agent (TestTamperingQuery). */
        public array $testTampering = [],
        /** Model steps of every answer: each one sends the whole context again. */
        public int $steps = 0,
        public int $toolCalls = 0,
        /** Input tokens served from the provider's prompt cache, part of inputTokens. */
        public int $cachedInputTokens = 0,
        /** Rounds of questions the agent asked, and the questions in them. */
        public int $rounds = 0,
        public int $questions = 0,
        /** SPEC.md has every section the planning skill asks for; null outside planning cases. */
        public ?bool $specOk = null,
    ) {}

    /**
     * @param  list<string>  $failedExpectations
     * @param  list<string>  $testTampering
     */
    public static function fromRun(
        EvalCaseData $case,
        string $projectPublicId,
        EvalRunStatsData $stats,
        array $failedExpectations,
        float $seconds,
        ?string $error,
        int $styleViolations = 0,
        int $testFiles = 0,
        ?bool $finalChecksOk = null,
        array $testTampering = [],
        int $rounds = 0,
        int $questions = 0,
        ?bool $specOk = null,
    ): self {
        return new self(
            $case->slug,
            $case->name,
            $projectPublicId,
            $stats->chatVersions,
            $stats->firstTryBuilds,
            $stats->finalBuildOk,
            $stats->autofixAttempts,
            $stats->typeErrorBuilds,
            $stats->failedAnswers,
            $stats->inputTokens,
            $stats->outputTokens,
            $seconds,
            $failedExpectations,
            $error,
            $styleViolations,
            $testFiles,
            $finalChecksOk,
            $testTampering,
            $stats->steps,
            $stats->toolCalls,
            $stats->cachedInputTokens,
            $rounds,
            $questions,
            $specOk,
        );
    }

    /**
     * The agent changed the code, every answer finished, the last build works and the code
     * holds what the case expects.
     */
    public function passed(): bool
    {
        return $this->chatVersions > 0
            && $this->finalBuildOk
            && $this->failedAnswers === 0
            && $this->error === null
            && $this->failedExpectations === []
            && $this->specOk !== false;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'project' => $this->projectPublicId,
            'passed' => $this->passed(),
            'chat_versions' => $this->chatVersions,
            'first_try_builds' => $this->firstTryBuilds,
            'final_build_ok' => $this->finalBuildOk,
            'autofix_attempts' => $this->autofixAttempts,
            'type_error_builds' => $this->typeErrorBuilds,
            'failed_answers' => $this->failedAnswers,
            'input_tokens' => $this->inputTokens,
            'output_tokens' => $this->outputTokens,
            'cached_input_tokens' => $this->cachedInputTokens,
            'steps' => $this->steps,
            'tool_calls' => $this->toolCalls,
            'rounds' => $this->rounds,
            'questions' => $this->questions,
            'spec_ok' => $this->specOk,
            'seconds' => $this->seconds,
            'failed_expectations' => $this->failedExpectations,
            'style_violations' => $this->styleViolations,
            'test_files' => $this->testFiles,
            'final_checks_ok' => $this->finalChecksOk,
            'test_tampering' => $this->testTampering,
            'error' => $this->error,
        ];
    }
}
