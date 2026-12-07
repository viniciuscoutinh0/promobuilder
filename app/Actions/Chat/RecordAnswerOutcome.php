<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Actions\Projects\LockProject;
use App\Actions\Versions\RecordVersion;
use App\Data\Chat\AnswerOutcomeData;
use App\Enums\MessageKind;
use App\Enums\MessageStatus;
use App\Enums\SpecDraftState;
use App\Enums\VersionSource;
use App\Models\Message;
use App\Models\Project;
use App\Queries\Chat\PreviousRequestQuery;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Completes a finished agent run: its commit becomes the new version, its spec draft the pending
 * one, and the answer gets its text and numbers. Version first, then Completed, under the project
 * lock a manual save also takes: a save cannot slip in between and end up older than the version.
 */
final readonly class RecordAnswerOutcome
{
    private const int SUMMARY_LIMIT = 250;

    public function __construct(
        private LockProject $lockProject,
        private RecordVersion $recordVersion,
        private ProjectWorkspace $workspace,
        private PreviousRequestQuery $previousRequest,
    ) {}

    /**
     * @return bool False when the person stopped the answer meanwhile: the commit is undone, nothing recorded.
     */
    public function handle(Project $project, AnswerOutcomeData $outcome): bool
    {
        return DB::transaction(function () use ($project, $outcome): bool {
            $this->lockProject->handle($project);
            $answer = $outcome->answer;

            if (Message::query()->whereKey($answer->id)->lockForUpdate()->value('status') !== MessageStatus::Running) {
                if ($outcome->commitSha !== null && $outcome->headBefore !== null) {
                    $this->workspace->resetTo($project, $outcome->headBefore);
                }

                return false;
            }

            if ($outcome->commitSha !== null) {
                $attempt = $outcome->request->autofixAttempt();

                $this->recordVersion->handle(
                    $project,
                    $outcome->commitSha,
                    $attempt > 0 ? VersionSource::Autofix : VersionSource::Chat,
                    $this->summary($outcome->request),
                    $outcome->request->user,
                    $answer->id,
                    $attempt,
                );
            }

            if ($outcome->specDraft !== null) {
                $project->messages()
                    ->where('spec_state', SpecDraftState::Pending->value)
                    ->update(['spec_state' => SpecDraftState::Superseded->value]);
            }

            $run = $outcome->run;
            $answer->update([
                'spec_draft' => $outcome->specDraft,
                'spec_state' => $outcome->specDraft !== null ? SpecDraftState::Pending : null,
                'status' => MessageStatus::Completed,
                'content' => $run->text !== '' ? $run->text : ($run->questions !== null ? 'Antes de começar, preciso de algumas respostas.' : 'Pronto.'),
                'questions' => $run->questions,
                'activity' => $run->activity,
                'plan_mode' => $run->planning,
                'model' => $run->model,
                'ai_provider_id' => $run->aiProviderId,
                'input_tokens' => $run->usage->inputTokens,
                'output_tokens' => $run->usage->outputTokens,
                'cache_write_tokens' => $run->usage->cacheWriteInputTokens,
                'reasoning_tokens' => $run->usage->reasoningTokens,
                'steps' => $run->steps,
                'tool_calls' => $run->toolCalls,
                'cached_input_tokens' => $run->cachedInputTokens,
            ]);

            return true;
        });
    }

    private function summary(Message $request): string
    {
        return match (true) {
            $request->autofixAttempt() > 0 => Message::AUTOFIX_TITLE." (tentativa {$request->autofixAttempt()})",
            // Answers say little about the change; the request the interview started from names it.
            $request->kind === MessageKind::Answers => Str::limit($this->previousRequest->handle($request, MessageKind::Prompt)?->content ?? $request->content, self::SUMMARY_LIMIT),
            default => Str::limit($request->content, self::SUMMARY_LIMIT),
        };
    }
}
