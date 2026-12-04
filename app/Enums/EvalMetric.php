<?php

declare(strict_types=1);

namespace App\Enums;

use App\Data\Evals\EvalResultData;

/**
 * Every measure of an eval case, declared once (docs/design.md, 8): its key in the report, how the
 * run totals it, and its column in the console table. Adding a metric is a property on
 * EvalResultData plus a case here; the report, the totals and the table follow.
 */
enum EvalMetric: string
{
    case ChatVersions = 'chat_versions';
    case FirstTryBuilds = 'first_try_builds';
    case FinalBuildOk = 'final_build_ok';
    case AutofixAttempts = 'autofix_attempts';
    case TypeErrorBuilds = 'type_error_builds';
    case FailedAnswers = 'failed_answers';
    case InputTokens = 'input_tokens';
    case OutputTokens = 'output_tokens';
    case CachedInputTokens = 'cached_input_tokens';
    case Steps = 'steps';
    case ToolCalls = 'tool_calls';
    case Rounds = 'rounds';
    case Questions = 'questions';
    case SpecOk = 'spec_ok';
    case Seconds = 'seconds';
    case StyleViolations = 'style_violations';
    case TestFiles = 'test_files';
    case FinalChecksOk = 'final_checks_ok';
    case TestTampering = 'test_tampering';

    /**
     * The value of one case, as the report stores it.
     *
     * @return int|float|bool|list<string>|null
     */
    public function of(EvalResultData $result): int|float|bool|array|null
    {
        return match ($this) {
            self::ChatVersions => $result->chatVersions,
            self::FirstTryBuilds => $result->firstTryBuilds,
            self::FinalBuildOk => $result->finalBuildOk,
            self::AutofixAttempts => $result->autofixAttempts,
            self::TypeErrorBuilds => $result->typeErrorBuilds,
            self::FailedAnswers => $result->failedAnswers,
            self::InputTokens => $result->inputTokens,
            self::OutputTokens => $result->outputTokens,
            self::CachedInputTokens => $result->cachedInputTokens,
            self::Steps => $result->steps,
            self::ToolCalls => $result->toolCalls,
            self::Rounds => $result->rounds,
            self::Questions => $result->questions,
            self::SpecOk => $result->specOk,
            self::Seconds => $result->seconds,
            self::StyleViolations => $result->styleViolations,
            self::TestFiles => $result->testFiles,
            self::FinalChecksOk => $result->finalChecksOk,
            self::TestTampering => $result->testTampering,
        };
    }

    /**
     * The run's total of this metric; null when the totals leave it out (it only makes sense per case
     * or in a rate, see EvalReports::totals).
     *
     * @param  list<EvalResultData>  $results
     */
    public function total(array $results): int|float|null
    {
        $values = array_map(fn (EvalResultData $result): mixed => $this->of($result), $results);

        return match ($this) {
            self::ChatVersions, self::FirstTryBuilds, self::FinalBuildOk, self::FailedAnswers, self::SpecOk => null,
            self::FinalChecksOk => count(array_filter($values, fn (mixed $value): bool => $value === true)),
            self::TestTampering => array_sum(array_map(count(...), $values)),
            self::Seconds => round(array_sum($values), 1),
            default => array_sum($values),
        };
    }

    /**
     * The console table's column for this metric; null when it has none (or shares another's).
     */
    public function column(): ?string
    {
        return match ($this) {
            self::FirstTryBuilds => 'Build 1ª',
            self::FinalBuildOk => 'Build final',
            self::AutofixAttempts => 'Auto-fix',
            self::TypeErrorBuilds => 'Erros de tipo',
            self::InputTokens => 'Tokens',
            self::Steps => 'Passos',
            self::Rounds => 'Rodadas',
            self::Seconds => 'Tempo',
            self::StyleViolations => 'Cores fora do DS',
            self::TestFiles => 'Testes',
            self::FinalChecksOk => 'Checks finais',
            self::TestTampering => 'Testes enfraquecidos',
            default => null,
        };
    }

    public function cell(EvalResultData $result): string
    {
        return match ($this) {
            self::FirstTryBuilds => "{$result->firstTryBuilds}/{$result->chatVersions}",
            self::FinalBuildOk => $result->finalBuildOk ? 'ok' : 'falhou',
            self::FinalChecksOk => match ($result->finalChecksOk) {
                true => 'ok',
                false => 'falhou',
                null => '-',
            },
            self::InputTokens => (string) ($result->inputTokens + $result->outputTokens),
            self::Seconds => "{$result->seconds}s",
            self::TestTampering => (string) count($result->testTampering),
            default => (string) json_encode($this->of($result)),
        };
    }

    /**
     * @return list<self>
     */
    public static function columns(): array
    {
        return array_values(array_filter(self::cases(), fn (self $metric): bool => $metric->column() !== null));
    }
}
