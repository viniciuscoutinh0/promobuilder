<?php

declare(strict_types=1);

use App\Data\Evals\EvalResultData;

it('stores every metric of a case in the report', function (): void {
    $result = new EvalResultData(
        slug: 'caso', name: 'Caso', projectPublicId: 'p1',
        chatVersions: 2, firstTryBuilds: 1, finalBuildOk: true, autofixAttempts: 1,
        typeErrorBuilds: 0, failedAnswers: 0, inputTokens: 100, outputTokens: 10,
        seconds: 1.25, failedExpectations: [], error: null, testTampering: ['x'],
    );

    expect($result->toArray())
        ->toMatchArray(['slug' => 'caso', 'passed' => true, 'chat_versions' => 2, 'seconds' => 1.25, 'test_tampering' => ['x'], 'spec_ok' => null]);
});
