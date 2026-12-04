<?php

declare(strict_types=1);

use App\Data\Evals\EvalResultData;
use App\Services\Evals\EvalReports;

function evalResult(array $overrides = []): EvalResultData
{
    return new EvalResultData(...[
        'slug' => 'caso', 'name' => 'Caso', 'projectPublicId' => 'p1',
        'chatVersions' => 2, 'firstTryBuilds' => 1, 'finalBuildOk' => true, 'autofixAttempts' => 1,
        'typeErrorBuilds' => 0, 'failedAnswers' => 0, 'inputTokens' => 100, 'outputTokens' => 10,
        'seconds' => 1.25, 'failedExpectations' => [], 'error' => null,
        ...$overrides,
    ]);
}

it('totals each metric over the cases, with the pass and per-step rates', function (): void {
    $totals = app(EvalReports::class)->totals([
        evalResult(['steps' => 4, 'toolCalls' => 2, 'finalChecksOk' => true, 'testTampering' => ['v2 a.test.ts: it.skip(']]),
        evalResult(['finalBuildOk' => false, 'steps' => 1, 'toolCalls' => 3, 'seconds' => 2.5]),
    ]);

    expect($totals)->toMatchArray([
        'cases' => 2,
        'passed' => 1,
        'pass_rate' => 0.5,
        'first_try_rate' => 0.5,
        'autofix_attempts' => 2,
        'input_tokens' => 200,
        'final_checks_ok' => 1,
        'test_tampering' => 1,
        'seconds' => 3.8,
        'tool_calls_per_step' => 1.0,
        'input_tokens_per_step' => 40,
    ])->not->toHaveKeys(['chat_versions', 'final_build_ok', 'spec_ok']);
});

it('stores every metric of a case in the report', function (): void {
    expect(evalResult(['testTampering' => ['x']])->toArray())
        ->toMatchArray(['slug' => 'caso', 'passed' => true, 'chat_versions' => 2, 'seconds' => 1.25, 'test_tampering' => ['x'], 'spec_ok' => null]);
});
