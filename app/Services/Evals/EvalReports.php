<?php

declare(strict_types=1);

namespace App\Services\Evals;

use App\Data\Evals\EvalResultData;
use Illuminate\Support\Facades\File;

/**
 * Eval reports: one JSON file per run, named by when it ran, so runs compare over time.
 */
final readonly class EvalReports
{
    /**
     * @param  list<EvalResultData>  $results
     * @param  array<string, string>  $models
     * @return string The report's path.
     */
    public function save(string $directory, array $results, array $models): string
    {
        File::ensureDirectoryExists($directory);
        $path = rtrim($directory, '/').'/'.now()->format('Ymd-His').'.json';

        File::put($path, (string) json_encode([
            'ran_at' => now()->toIso8601String(),
            'models' => $models,
            'results' => array_map(fn (EvalResultData $result): array => $result->toArray(), $results),
            'totals' => $this->totals($results),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $path;
    }

    /**
     * The newest report other than $except, as {file, totals}.
     *
     * @return array{file: string, totals: array<string, int|float>}|null
     */
    public function previous(string $directory, string $except): ?array
    {
        $files = array_values(array_filter(
            File::glob(rtrim($directory, '/').'/*.json'),
            fn (string $file): bool => realpath($file) !== realpath($except),
        ));
        sort($files);
        $file = end($files);

        if ($file === false) {
            return null;
        }

        $report = json_decode(File::get($file), true);
        if (! is_array($report) || ! is_array($report['totals'] ?? null)) {
            return null;
        }

        return ['file' => basename($file), 'totals' => $report['totals']];
    }

    /**
     * @param  list<EvalResultData>  $results
     * @return array{cases: int, passed: int, pass_rate: float, first_try_rate: float, autofix_attempts: int, type_error_builds: int, style_violations: int, test_files: int, test_tampering: int, rounds: int, questions: int, final_checks_ok: int, steps: int, tool_calls: int, tool_calls_per_step: float, input_tokens_per_step: int, input_tokens: int, cached_input_tokens: int, output_tokens: int, seconds: float}
     */
    public function totals(array $results): array
    {
        $cases = count($results);
        $chatVersions = array_sum(array_map(fn (EvalResultData $result): int => $result->chatVersions, $results));
        $firstTry = array_sum(array_map(fn (EvalResultData $result): int => $result->firstTryBuilds, $results));
        $passed = count(array_filter($results, fn (EvalResultData $result): bool => $result->passed()));
        $steps = array_sum(array_map(fn (EvalResultData $result): int => $result->steps, $results));
        $toolCalls = array_sum(array_map(fn (EvalResultData $result): int => $result->toolCalls, $results));
        $inputTokens = array_sum(array_map(fn (EvalResultData $result): int => $result->inputTokens, $results));

        return [
            'cases' => $cases,
            'passed' => $passed,
            'pass_rate' => $cases === 0 ? 0.0 : round($passed / $cases, 3),
            'first_try_rate' => $chatVersions === 0 ? 0.0 : round($firstTry / $chatVersions, 3),
            'autofix_attempts' => array_sum(array_map(fn (EvalResultData $result): int => $result->autofixAttempts, $results)),
            'type_error_builds' => array_sum(array_map(fn (EvalResultData $result): int => $result->typeErrorBuilds, $results)),
            'style_violations' => array_sum(array_map(fn (EvalResultData $result): int => $result->styleViolations, $results)),
            'test_files' => array_sum(array_map(fn (EvalResultData $result): int => $result->testFiles, $results)),
            'test_tampering' => array_sum(array_map(fn (EvalResultData $result): int => count($result->testTampering), $results)),
            'rounds' => array_sum(array_map(fn (EvalResultData $result): int => $result->rounds, $results)),
            'questions' => array_sum(array_map(fn (EvalResultData $result): int => $result->questions, $results)),
            'final_checks_ok' => count(array_filter($results, fn (EvalResultData $result): bool => $result->finalChecksOk === true)),
            'steps' => $steps,
            'tool_calls' => $toolCalls,
            // Above 1: the model asks for several tools in one step.
            'tool_calls_per_step' => $steps === 0 ? 0.0 : round($toolCalls / $steps, 2),
            'input_tokens_per_step' => $steps === 0 ? 0 : intdiv($inputTokens, $steps),
            'input_tokens' => $inputTokens,
            'cached_input_tokens' => array_sum(array_map(fn (EvalResultData $result): int => $result->cachedInputTokens, $results)),
            'output_tokens' => array_sum(array_map(fn (EvalResultData $result): int => $result->outputTokens, $results)),
            'seconds' => round(array_sum(array_map(fn (EvalResultData $result): float => $result->seconds, $results)), 1),
        ];
    }
}
