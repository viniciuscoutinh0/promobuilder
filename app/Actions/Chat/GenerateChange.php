<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Actions\Autofix\StartAutofix;
use App\Actions\Versions\CommitAndRecord;
use App\Ai\AgentRun;
use App\Ai\Agents\CodeAgent;
use App\Ai\Interview\Interview;
use App\Ai\Prompts\RequestPrompt;
use App\Data\Chat\AnswerOutcomeData;
use App\Enums\AgentModelRole;
use App\Enums\MessageStatus;
use App\Events\GenerationUpdated;
use App\Exceptions\Ai\AiNotConfigured;
use App\Models\Message;
use App\Models\Project;
use App\Queries\Chat\InterviewForRequestQuery;
use App\Queries\Chat\PendingSpecDraftQuery;
use App\Queries\Files\ProjectFilesByIdsQuery;
use App\Queries\Skills\MessageSkillsQuery;
use App\Services\Ai\AgentModels;
use App\Services\Chat\CancellationSignal;
use App\Services\Workspace\ProjectSpec;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\TextUsage;
use Throwable;

final readonly class GenerateChange
{
    public function __construct(
        private ProjectWorkspace $workspace,
        private ProjectSpec $spec,
        private RequestPrompt $requestPrompt,
        private RecordAnswerOutcome $recordOutcome,
        private CommitAndRecord $commitAndRecord,
        private FailGeneration $failGeneration,
        private RecordTokenUsage $recordTokenUsage,
        private CancellationSignal $cancellation,
        private InterviewForRequestQuery $interviewFor,
        private PendingSpecDraftQuery $pendingDraft,
        private MessageSkillsQuery $messageSkills,
        private ProjectFilesByIdsQuery $filesByIds,
        private AgentModels $agentModels,
    ) {}

    public function handle(Message $prompt, Message $answer): void
    {
        // Only a queued answer starts: one stopped while it waited stays cancelled.
        $started = Message::query()
            ->whereKey($answer->id)
            ->where('status', MessageStatus::Pending->value)
            ->update(['status' => MessageStatus::Running->value]);

        if ($started === 0) {
            return;
        }

        try {
            $this->run($prompt, $answer->refresh());
        } finally {
            $this->cancellation->clear($answer);
        }
    }

    private function run(Message $prompt, Message $answer): void
    {
        $project = $prompt->project()->firstOrFail();

        // A crashed earlier run may have left edits behind; never commit them under this prompt.
        $this->workspace->discardChanges($project);

        GenerationUpdated::send($answer, '', 'Analisando o pedido');

        $interview = new Interview($this->interviewFor->handle($prompt));
        // The planning mode works on the pending draft, if any, written in the workspace for this run only.
        $specBefore = $interview->policy->planning ? $this->spec->openDraft($project, $this->pendingDraft->handle($project)?->spec_draft) : null;
        $requestSkills = $this->messageSkills->handle($prompt->skills ?? []);
        // What the agent really gets, for the feedback page: a skill turned off since the request was sent is not.
        $answer->skillsUsed()->sync($requestSkills->modelKeys());
        $agent = new CodeAgent($project, $this->workspace, $this->requestPrompt->history($prompt), $interview, $requestSkills);
        // The last repair attempt: the code model already failed, escalate.
        $role = $prompt->autofixAttempt() >= StartAutofix::MAX_ATTEMPTS ? AgentModelRole::Autofix : AgentModelRole::Code;

        try {
            $agentModel = $this->agentModels->for($role);
        } catch (AiNotConfigured $exception) {
            $this->failGeneration->handle($answer, $exception->getMessage());

            return;
        }

        $run = new AgentRun($answer, $agent, $agentModel);

        // The person may stop the answer at any stream event (docs/design.md, "Cancelar respostas e aprovar a spec").
        $stopIfRequested = function () use ($project, $prompt, $answer, $run): bool {
            if (! $this->cancellation->raised($answer)) {
                return false;
            }

            $this->stop($project, $prompt, $answer, $run, $run->completedUsage());

            return true;
        };

        try {
            $attached = $this->filesByIds->handle($project, $prompt->attachments ?? []);
            $response = $agent->stream(
                $this->requestPrompt->text($project, $prompt, $attached, $requestSkills),
                attachments: $this->requestPrompt->attachments($attached),
                provider: $agentModel->provider,
                model: $agentModel->model,
            );

            foreach ($response as $event) {
                if ($stopIfRequested()) {
                    return;
                }

                $run->record($event);
            }

            $run->finish($response->text, $response->usage);

            if ($stopIfRequested()) {
                return;
            }

            // The commit and its version go together: a failure recording it undoes the commit too.
            $recorded = $interview->policy->planning
                ? $this->recordOutcome->handle($project, new AnswerOutcomeData($prompt, $answer, $run->result($interview), specDraft: $this->spec->takeDraft($project, $specBefore)))
                : $this->commitAndRecord->handle(
                    $project,
                    Str::limit($prompt->content, 72),
                    fn (?string $sha, string $headBefore): bool => $this->recordOutcome->handle($project, new AnswerOutcomeData($prompt, $answer, $run->result($interview), $sha, $headBefore)),
                );
        } catch (Throwable $exception) {
            // Stopped by the person while the call was failing: a cancellation, not a failure.
            if ($stopIfRequested()) {
                return;
            }

            // A stop that landed meanwhile keeps the answer cancelled, but this run's edits still go.
            if (! $this->failGeneration->handle($answer, Str::limit($exception->getMessage(), 2000), $run->text)) {
                $this->workspace->discardChanges($project);
            }

            // The finished steps were billed all the same: they count on the answer and in the quota.
            $usage = $run->completedUsage();
            $answer->update(['activity' => $run->storedActivity(), ...$this->numbers($run, $usage)]);
            $this->recordUsage($prompt, $usage);

            throw $exception;
        }

        if (! $recorded) {
            $this->stop($project, $prompt, $answer, $run, $run->usage);

            return;
        }

        $this->recordUsage($prompt, $run->usage);
        GenerationUpdated::send($answer, $answer->content);
    }

    /**
     * The person stopped the answer: nothing of this run reaches the project. The text so far stays,
     * shown as cancelled.
     */
    private function stop(Project $project, Message $prompt, Message $answer, AgentRun $run, TextUsage $usage): void
    {
        $this->workspace->discardChanges($project);
        $answer->update([
            'status' => MessageStatus::Cancelled,
            'content' => trim($run->text),
            'activity' => $run->storedActivity(),
            ...$this->numbers($run, $usage),
        ]);

        // What the finished steps spent counts in the quota; the step in flight is not known.
        $this->recordUsage($prompt, $usage);
        GenerationUpdated::send($answer, $answer->content);
    }

    /**
     * What an unfinished run spent, as its answer stores it.
     *
     * @return array<string, int|string|null>
     */
    private function numbers(AgentRun $run, TextUsage $usage): array
    {
        return [
            'model' => $run->model,
            'ai_provider_id' => $run->agentModel->aiProviderId,
            'input_tokens' => $usage->inputTokens,
            'output_tokens' => $usage->outputTokens,
            'cached_input_tokens' => $usage->cacheReadInputTokens,
            'cache_write_tokens' => $usage->cacheWriteInputTokens,
            'reasoning_tokens' => $usage->reasoningTokens,
        ];
    }

    private function recordUsage(Message $prompt, TextUsage $usage): void
    {
        if ($prompt->user_id !== null) {
            rescue(fn () => $this->recordTokenUsage->handle($prompt->user_id, $usage->inputTokens, $usage->outputTokens));
        }
    }
}
