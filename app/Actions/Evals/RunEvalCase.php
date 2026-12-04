<?php

declare(strict_types=1);

namespace App\Actions\Evals;

use App\Actions\Chat\AnswerQuestions;
use App\Actions\Chat\ApproveSpecDraft;
use App\Actions\Chat\SendMessage;
use App\Actions\Files\StoreProjectFile;
use App\Actions\Projects\CreateProject;
use App\Ai\Interview\Interview;
use App\Data\Evals\EvalCaseData;
use App\Data\Evals\EvalResultData;
use App\Enums\GrantStatus;
use App\Enums\MessageKind;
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
     * Sections the planning skill asks for (resources/agent-skills/planning/SKILL.md).
     */
    private const array SPEC_SECTIONS = ['Objetivo', 'Quem usa e acesso', 'Telas e fluxos', 'Dados', 'Regras de negócio', 'Fora do escopo', 'Decisões assumidas'];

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
        private ApproveSpecDraft $approveSpecDraft,
        private StoreProjectFile $storeProjectFile,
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

        $skills = [];
        foreach ($case->skills as $name) {
            $skills[] = AgentSkill::query()->where('name', $name)->usable()->value('id')
                ?? throw UnknownEvalSkill::named($case->slug, $name);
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

        $project->agentSkills()->attach($skills, ['activated_by' => $user->id]);

        $error = null;
        try {
            $attachments = $this->uploadFiles($case, $project, $user);

            foreach ($case->prompts as $index => $prompt) {
                $this->sendMessage->handle($project, $user, $prompt, planMode: $case->plan && $index === 0, attachments: $index === 0 ? $attachments : []);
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
            testFiles: AppCodePaths::countTests($this->workspace->listFiles($project)),
            finalChecksOk: $this->finalChecks($project->public_id, $this->workspace->head($project)),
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

    /**
     * Answers every round the agent asks with its recommended options, as a person who agrees with
     * all of them would, then approves the spec draft and builds from it when a planning interview ends.
     */
    private function settleInterview(Project $project, User $user): void
    {
        for ($turn = 0; $turn < Interview::MAX_ROUNDS + 2; $turn++) {
            $round = $this->openRound->handle($project);

            if ($round !== null) {
                $this->answerQuestions->handle($round, $user, $this->recommended((array) $round->questions));

                continue;
            }

            // The interview ended with a spec draft: approve it, as the person would, and build (ADR 0006).
            $draft = $this->pendingDraft->handle($project);

            if ($draft !== null) {
                $this->approveSpecDraft->handle($draft, $user);
                $this->sendMessage->handle($project, $user, 'Construa o app seguindo o SPEC.md.', MessageKind::BuildSpec);
            }

            return;
        }
    }

    /**
     * @param  list<array{id: string, type: string, options: list<array{id: string, recommended: bool}>}>  $questions
     * @return array<string, array{options: list<string>, other: null}>
     */
    private function recommended(array $questions): array
    {
        $answers = [];
        foreach ($questions as $question) {
            $ids = array_values(array_map(fn (array $option): string => $option['id'], array_filter($question['options'], fn (array $option): bool => $option['recommended'])));
            $answers[$question['id']] = ['options' => $question['type'] === 'single' ? array_slice($ids, 0, 1) : $ids, 'other' => null];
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
            $spec = in_array('SPEC.md', $this->workspace->listFiles($project), true) ? $this->workspace->readFile($project, 'SPEC.md') : '';
            $specOk = collect(self::SPEC_SECTIONS)->every(fn (string $section): bool => preg_match('/^## '.preg_quote($section, '/').'\s*$/mu', $spec) === 1);
        }

        return [
            'rounds' => $rounds->count(),
            'questions' => $rounds->sum(fn (Message $message): int => count((array) $message->questions)),
            'specOk' => $specOk,
        ];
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
