<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Actions\Autofix\StartAutofix;
use App\Actions\Nakanos\ChargeAnswer;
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
        private ChargeAnswer $chargeAnswer,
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
        // The last repair attempt: the code model already failed, escalate.
        $role = $prompt->autofixAttempt() >= StartAutofix::MAX_ATTEMPTS ? AgentModelRole::Autofix : AgentModelRole::Code;

        try {
            $agentModel = $this->agentModels->for($role);
        } catch (AiNotConfigured $exception) {
            $this->failGeneration->handle($answer, $exception->getMessage());

            return;
        }

        // A crashed earlier run may have left edits behind; never commit them under this prompt.
        $this->workspace->discardChanges($project);

        GenerationUpdated::send($answer, '', 'Analisando o pedido');

        $interview = new Interview($this->interviewFor->handle($prompt));
        // The planning mode works on the pending draft, if any, written in the workspace for this run only.
        $specBefore = $interview->policy->planning ? $this->spec->openDraft($project, $this->pendingDraft->handle($project)?->spec_draft) : null;
        $requestSkills = $this->messageSkills->handle($prompt->skills ?? []);
        // What the agent really gets, for the feedback page: a skill turned off since the request was sent is not.
        $answer->skillsUsed()->sync($requestSkills->modelKeys());
        $requester = $prompt->user()->first() ?? $project->owner()->firstOrFail();
        $agent = new CodeAgent($project, $this->workspace, $this->requestPrompt->history($prompt), $interview, $requestSkills, $requester);
        $run = new AgentRun($answer, $agent, $agentModel);

        // The person may stop the answer at any stream event (docs/design.md, "Cancelar respostas e
        // aprovar a spec"). Between events the flag is read at most once a second: a stream sends
        // many events a second, and the cache may be the database.
        $checkedAt = 0.0;
        $stopIfRequested = function (bool $now = false) use ($project, $prompt, $answer, $run, &$checkedAt): bool {
            if (! $now && microtime(true) - $checkedAt < 1.0) {
                return false;
            }

            $checkedAt = microtime(true);

            if (! $this->cancellation->raised($answer)) {
                return false;
            }

            $this->stop($project, $prompt, $answer, $run);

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

            $run->finish($response->text);

            if ($stopIfRequested(now: true)) {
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
            if ($stopIfRequested(now: true)) {
                return;
            }

            // A stop that landed meanwhile keeps the answer cancelled, but this run's edits still go.
            // The finished steps were billed all the same: they count on the answer and in nakanos.
            if (! $this->failGeneration->handle($answer, Str::limit($exception->getMessage(), 2000), $run->text, $run->spent())) {
                $this->workspace->discardChanges($project);
            }

            $this->charge($prompt, $answer, $run->usage());

            throw $exception;
        }

        if (! $recorded) {
            $this->stop($project, $prompt, $answer, $run);

            return;
        }

        $this->charge($prompt, $answer, $run->usage());
        GenerationUpdated::send($answer, $answer->content);
    }

    /**
     * The person stopped the answer: nothing of this run reaches the project. The text so far stays,
     * shown as cancelled.
     */
    private function stop(Project $project, Message $prompt, Message $answer, AgentRun $run): void
    {
        $this->workspace->discardChanges($project);
        $answer->update([
            'status' => MessageStatus::Cancelled,
            'finished_at' => now(),
            'content' => trim($run->text),
            ...$run->spent(),
        ]);

        // What the finished steps spent is charged; the step in flight is not known.
        $this->charge($prompt, $answer, $run->usage());
        GenerationUpdated::send($answer, $answer->content);
    }

    /**
     * A failure charging must not fail an answer that is already done; it is reported.
     */
    private function charge(Message $prompt, Message $answer, TextUsage $usage): void
    {
        rescue(fn () => $this->chargeAnswer->handle($prompt, $answer, $usage));
    }
}
