<?php

declare(strict_types=1);

namespace App\Queries\Evals;

use App\Data\Evals\EvalRunStatsData;
use App\Enums\BuildStatus;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\VersionSource;
use App\Models\Project;
use App\Models\Version;

final readonly class EvalRunStatsQuery
{
    /**
     * In the builder's log when tsc rejects the code (.docker/builder/checks/typecheck.mjs): at the
     * start, or after the "Checks failed" line of the build gate (checks/gate.mjs).
     */
    private const string TYPE_CHECK_FAILED = 'Type check failed';

    public function handle(Project $project): EvalRunStatsData
    {
        $versions = $project->versions()
            ->whereIn('source', [VersionSource::Chat->value, VersionSource::Autofix->value])
            ->orderBy('number')
            ->get(['id', 'number', 'source', 'build_status', 'build_log']);
        $chat = $versions->where('source', VersionSource::Chat);
        $latest = $project->versions()->latest('number')->first(['id', 'build_status']);
        $answers = $project->messages()->where('role', MessageRole::Assistant->value);

        return new EvalRunStatsData(
            chatVersions: $chat->count(),
            firstTryBuilds: $chat->where('build_status', BuildStatus::Succeeded)->count(),
            finalBuildOk: $latest?->build_status === BuildStatus::Succeeded,
            autofixAttempts: $versions->where('source', VersionSource::Autofix)->count(),
            typeErrorBuilds: $versions->filter(fn (Version $version): bool => str_contains((string) $version->build_log, self::TYPE_CHECK_FAILED))->count(),
            failedAnswers: (clone $answers)->where('status', '!=', MessageStatus::Completed->value)->count(),
            inputTokens: (int) (clone $answers)->sum('input_tokens'),
            outputTokens: (int) (clone $answers)->sum('output_tokens'),
            steps: (int) (clone $answers)->sum('steps'),
            toolCalls: (int) (clone $answers)->sum('tool_calls'),
            cachedInputTokens: (int) (clone $answers)->sum('cached_input_tokens'),
        );
    }
}
