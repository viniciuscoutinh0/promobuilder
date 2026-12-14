<?php

declare(strict_types=1);

namespace App\Actions\Evals;

use App\Actions\Chat\AnswerQuestions;
use App\Actions\Chat\BuildFromSpec;
use App\Actions\Chat\SendMessage;
use App\Actions\Files\StoreProjectFile;
use App\Actions\Projects\CreateProject;
use App\Data\Chat\ChatRequestData;
use App\Data\Chat\InterviewData;
use App\Data\Chat\QuestionData;
use App\Data\Evals\EvalCaseData;
use App\Data\Evals\EvalResultData;
use App\Enums\GrantStatus;
use App\Exceptions\Builder\BuilderException;
use App\Exceptions\Evals\EvalProviderUnavailable;
use App\Exceptions\Evals\EvalRequiresSyncQueue;
use App\Exceptions\Evals\UnknownEvalDataset;
use App\Exceptions\Evals\UnknownEvalSkill;
use App\Models\AgentSkill;
use App\Models\Dataset;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use App\Queries\Chat\OpenQuestionRoundQuery;
use App\Queries\Chat\PendingSpecDraftQuery;
use App\Queries\Evals\EvalRunStatsQuery;
use App\Queries\Evals\StyleViolationsQuery;
use App\Queries\Evals\TestTamperingQuery;
use App\Queries\Evals\UnmetEvalExpectationsQuery;
use App\Services\Builder\BuilderClient;
use App\Services\Evals\AppCodePaths;
use App\Services\Workspace\ProjectSpec;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Http\UploadedFile;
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
        private AnswerQuestions $answerQuestions,
        private OpenQuestionRoundQuery $openRound,
        private PendingSpecDraftQuery $pendingDraft,
        private BuildFromSpec $buildFromSpec,
        private StoreProjectFile $storeProjectFile,
        private ProjectSpec $spec,
    ) {}

    public function handle(EvalCaseData $case, User $user): EvalResultData
    {
        $connection = (string) config('queue.default');
        if ($connection !== 'sync') {
            throw EvalRequiresSyncQueue::using($connection);
        }

        $datasets = [];
        foreach ($case->datasets as $name) {
            $datasets[] = Dataset::query()->where('name', $name)->first(['id', 'is_restricted', 'is_global'])
                ?? throw UnknownEvalDataset::named($case->slug, $name);
        }

        $skills = [];
        foreach ($case->skills as $name) {
            $skills[] = AgentSkill::query()->where('name', $name)->usable()->value('id')
                ?? throw UnknownEvalSkill::named($case->slug, $name);
        }

        $started = microtime(true);
        $project = $this->createProject->handle($user, "Eval: {$case->name}", $case->kind);

        foreach ($datasets as $dataset) {
            if (! $dataset->is_restricted) {
                $project->dataSources()->firstOrCreate(['grantable_type' => $dataset->getMorphClass(), 'grantable_id' => $dataset->id]);

                continue;
            }

            // The eval account cannot sign in, so approving it for every project it owns changes nothing else.
            $user->dataGrants()->updateOrCreate(
                ['grantable_type' => $dataset->getMorphClass(), 'grantable_id' => $dataset->id],
                ['status' => GrantStatus::Approved, 'reason' => "Eval {$case->slug}", 'decided_by' => $user->id, 'decided_at' => now()],
            );
        }

        $project->agentSkills()->attach($skills, ['activated_by' => $user->id]);

        if ($case->emails) {
            // Directly, not through EnableAppEmails: the eval only builds, it needs no provider to send through.
            $project->update(['emails_enabled_at' => now(), 'emails_enabled_by' => $user->id]);
        }

        $error = null;
        try {
            $attachments = $this->uploadFiles($case, $project, $user);

            foreach ($case->prompts as $index => $prompt) {
                $this->sendMessage->handle($project, $user, ChatRequestData::typed($prompt, $case->plan && $index === 0, $index === 0 ? $attachments : []));
                $this->settleInterview($project, $user);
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

        $interview = $this->interviewStats($project, $case);

        return EvalResultData::fromRun(
            case: $case,
            projectPublicId: $project->public_id,
            stats: $this->stats->handle($project),
            failedExpectations: $this->unmetExpectations->handle($project, $case),
            seconds: round(microtime(true) - $started, 1),
            error: $error,
            styleViolations: count($this->styleViolations->handle($project)),
            testFiles: AppCodePaths::countTests($this->workspace->listFiles($project), $project->kind),
            finalChecksOk: $this->finalChecks($project, $this->workspace->head($project)),
            testTampering: $this->testTampering->handle($project),
            rounds: $interview['rounds'],
            questions: $interview['questions'],
            specOk: $interview['specOk'],
        );
    }

    /**
     * Uploads the case's files as the person would; extraction runs right away on the eval's sync queue.
     *
     * @return list<int> the ids of the project files
     */
    private function uploadFiles(EvalCaseData $case, Project $project, User $user): array
    {
        $root = rtrim((string) config('promobuilder.evals.cases_path'), '/');

        return array_map(
            fn (string $path): int => $this->storeProjectFile->handle($project, $user, new UploadedFile("{$root}/{$path}", basename($path), null, null, true))->id,
            $case->files,
        );
    }

    private function settleInterview(Project $project, User $user): void
    {
        for ($turn = 0; $turn < InterviewData::MAX_ROUNDS + 2; $turn++) {
            $round = $this->openRound->handle($project);

            if ($round !== null) {
                $this->answerQuestions->handle($round, $user, $this->recommended($round->questions ?? []));

                continue;
            }

            // The interview ended with a spec draft: approve it, as the person would, and build (ADR 0006).
            $draft = $this->pendingDraft->handle($project);

            if ($draft !== null) {
                $this->buildFromSpec->handle($project, $user, $draft);
            }

            return;
        }
    }

    /**
     * @param  list<QuestionData>  $questions
     * @return array<string, array{options: list<string>, other: string|null}>
     */
    private function recommended(array $questions): array
    {
        $answers = [];
        foreach ($questions as $question) {
            $answers[$question->id] = $question->recommendedAnswer()->toArray();
        }

        return $answers;
    }

    /**
     * @return array{rounds: int, questions: int, specOk: bool|null}
     */
    private function interviewStats(Project $project, EvalCaseData $case): array
    {
        $rounds = $project->messages()->whereNotNull('questions')->get(['questions']);
        $specOk = null;

        if ($case->plan) {
            $specOk = $this->spec->hasEverySection($this->spec->read($project) ?? '', $project->kind);
        }

        return [
            'rounds' => $rounds->count(),
            'questions' => $rounds->sum(fn (Message $message): int => count($message->questions ?? [])),
            'specOk' => $specOk,
        ];
    }

    private function finalChecks(Project $project, string $sha): ?bool
    {
        try {
            return $this->builder->check($project, $sha)->passed;
        } catch (BuilderException) {
            return null;
        }
    }
}
