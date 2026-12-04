<?php

declare(strict_types=1);

namespace App\Queries\Evals;

use App\Data\Evals\EvalRunStatsData;
use App\Enums\BuildFailure;
use App\Enums\BuildStatus;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\VersionSource;
use App\Models\Project;

final readonly class EvalRunStatsQuery
{
    public function handle(Project $project): EvalRunStatsData
    {
        $versions = $project->versions()
            ->whereIn('source', [VersionSource::Chat->value, VersionSource::Autofix->value])
            ->orderBy('number')
            ->get(['id', 'number', 'source', 'build_status', 'build_failure']);
        $chat = $versions->where('source', VersionSource::Chat);
        $latest = $project->versions()->latest('number')->first(['id', 'build_status']);
        $answers = $project->messages()->where('role', MessageRole::Assistant->value);

        return new EvalRunStatsData(
            chatVersions: $chat->count(),
            firstTryBuilds: $chat->where('build_status', BuildStatus::Succeeded)->count(),
            finalBuildOk: $latest?->build_status === BuildStatus::Succeeded,
            autofixAttempts: $versions->where('source', VersionSource::Autofix)->count(),
            typeErrorBuilds: $versions->where('build_failure', BuildFailure::TypeCheck)->count(),
            failedAnswers: (clone $answers)->where('status', '!=', MessageStatus::Completed->value)->count(),
            inputTokens: (int) (clone $answers)->sum('input_tokens'),
            outputTokens: (int) (clone $answers)->sum('output_tokens'),
            steps: (int) (clone $answers)->sum('steps'),
            toolCalls: (int) (clone $answers)->sum('tool_calls'),
            cachedInputTokens: (int) (clone $answers)->sum('cached_input_tokens'),
        );
    }
}
