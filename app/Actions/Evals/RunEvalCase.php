<?php

declare(strict_types=1);

namespace App\Actions\Evals;

use App\Actions\Chat\SendMessage;
use App\Actions\Projects\CreateProject;
use App\Data\Evals\EvalCaseData;
use App\Data\Evals\EvalResultData;
use App\Enums\GrantStatus;
use App\Exceptions\Builder\BuilderException;
use App\Exceptions\Evals\EvalProviderUnavailable;
use App\Exceptions\Evals\EvalRequiresSyncQueue;
use App\Exceptions\Evals\UnknownEvalDataset;
use App\Models\Dataset;
use App\Models\User;
use App\Queries\Evals\EvalRunStatsQuery;
use App\Queries\Evals\StyleViolationsQuery;
use App\Queries\Evals\TestTamperingQuery;
use App\Queries\Evals\UnmetEvalExpectationsQuery;
use App\Services\Builder\BuilderClient;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Str;
use Laravel\Ai\Exceptions\FailoverableException;
use Throwable;

/**
 * Runs one eval case for real: a new project, the case's prompts through the normal chat flow
 * (agent, commit, build, auto-fix), then measures what happened.
 *
 * Needs the sync queue: each prompt, its build and its auto-fixes must finish before the next
 * prompt is sent and before the result is read.
 */
final readonly class RunEvalCase
{
    /**
     * Streamed responses report an empty balance as a plain error, not InsufficientCreditsException.
     */
    private const string OUT_OF_CREDITS = '/no credits remaining|insufficient_quota|exceeded your current quota/i';

    public function __construct(
        private CreateProject $createProject,
        private SendMessage $sendMessage,
        private EvalRunStatsQuery $stats,
        private UnmetEvalExpectationsQuery $unmetExpectations,
        private StyleViolationsQuery $styleViolations,
        private TestTamperingQuery $testTampering,
        private ProjectWorkspace $workspace,
        private BuilderClient $builder,
    ) {}

    public function handle(EvalCaseData $case, User $user): EvalResultData
    {
        $connection = (string) config('queue.default');
        if ($connection !== 'sync') {
            throw EvalRequiresSyncQueue::using($connection);
        }

        $datasets = [];
        foreach ($case->datasets as $name) {
            $datasets[] = Dataset::query()->where('name', $name)->first(['id'])
                ?? throw UnknownEvalDataset::named($case->slug, $name);
        }

        $started = microtime(true);
        $project = $this->createProject->handle($user, "Eval: {$case->name}");

        foreach ($datasets as $dataset) {
            $project->dataGrants()->create([
                'grantable_type' => 'dataset',
                'grantable_id' => $dataset->id,
                'status' => GrantStatus::Approved,
                'reason' => "Eval {$case->slug}",
                'requested_by' => $user->id,
                'decided_by' => $user->id,
                'decided_at' => now(),
            ]);
        }

        $error = null;
        try {
            foreach ($case->prompts as $prompt) {
                $this->sendMessage->handle($project, $user, $prompt);
            }
        } catch (FailoverableException $exception) {
            throw EvalProviderUnavailable::because($exception);
        } catch (Throwable $exception) {
            if (preg_match(self::OUT_OF_CREDITS, $exception->getMessage()) === 1) {
                throw EvalProviderUnavailable::because($exception);
            }

            // A failed run is a result to measure, not a reason to stop the other cases.
            $error = Str::limit($exception->getMessage(), 500);
        }

        return EvalResultData::fromRun(
            $case,
            $project->public_id,
            $this->stats->handle($project),
            $this->unmetExpectations->handle($project, $case),
            round(microtime(true) - $started, 1),
            $error,
            count($this->styleViolations->handle($project)),
            count(preg_grep('#^src/.+\.test\.tsx?$#', $this->workspace->listFiles($project)) ?: []),
            $this->finalChecks($project->public_id, $this->workspace->head($project)),
            $this->testTampering->handle($project),
        );
    }

    private function finalChecks(string $projectPublicId, string $sha): ?bool
    {
        try {
            return $this->builder->check($projectPublicId, $sha)->passed;
        } catch (BuilderException) {
            return null;
        }
    }
}
