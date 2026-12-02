<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Actions\Versions\RecordVersion;
use App\Ai\ActivityLog;
use App\Ai\Agents\CodeAgent;
use App\Ai\Interview\RoundText;
use App\Enums\FileKind;
use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\SpecDraftState;
use App\Enums\VersionSource;
use App\Events\GenerationUpdated;
use App\Models\AgentSkill;
use App\Models\Message;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\Version;
use App\Queries\Chat\CancellationRequestedQuery;
use App\Queries\Chat\InterviewForRequestQuery;
use App\Queries\Chat\PendingSpecDraftQuery;
use App\Queries\Chat\PreviousRequestQuery;
use App\Queries\Files\ProjectFilesByIdsQuery;
use App\Queries\Skills\MessageSkillsQuery;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Files\StoredDocument;
use Laravel\Ai\Files\StoredImage;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message as AiMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\Data\Step;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolResult;
use Throwable;

/**
 * Runs the coding agent for one prompt, commits its edits and records the new version.
 */
final readonly class GenerateChange
{
    /**
     * Streamed text is pushed to the browser in chunks, not per token.
     */
    private const int BROADCAST_EVERY_CHARS = 40;

    public function __construct(
        private ProjectWorkspace $workspace,
        private RecordVersion $recordVersion,
        private RecordTokenUsage $recordTokenUsage,
        private CancellationRequestedQuery $cancellationRequested,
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

        $answer->refresh();
        $project = $prompt->project()->firstOrFail();

        // A crashed earlier run may have left edits behind; never commit them under this prompt.
        $this->workspace->discardChanges($project);

        $this->broadcast($answer, '', 'Analisando o pedido');

        $interview = app(InterviewForRequestQuery::class)->handle($prompt);
        // The planning mode works on the pending draft, if any, written in the workspace for this run only.
        $specBefore = $interview->planning ? $this->openSpecDraft($project) : null;
        $requestSkills = app(MessageSkillsQuery::class)->handle($prompt->skills ?? []);
        // What the agent really gets, for the feedback page: a skill turned off since the request was sent is not.
        $answer->skillsUsed()->sync($requestSkills->modelKeys());
        $agent = new CodeAgent($project, $this->workspace, $this->history($project, $prompt), $interview, $requestSkills);
        $isAutofix = $prompt->kind === MessageKind::Autofix;
        $attempt = $isAutofix ? max(1, (int) $prompt->autofix_attempt) : 0;
        // Second repair attempt: the first model already failed once, escalate.
        $model = (string) config($attempt >= 2 ? 'promobuilder.models.smart' : 'promobuilder.models.code');
        $text = '';
        $lastBroadcastLength = 0;

        $steps = 0;
        $toolCalls = 0;
        $cachedInputTokens = 0;
        $activity = new ActivityLog;
        // The person may stop the answer at any stream event (docs/design.md, "Cancelar respostas e aprovar a spec").
        $stopIfRequested = function () use ($project, $prompt, $answer, $agent, &$text, $activity): bool {
            if (! $this->cancellationRequested->handle($answer)) {
                return false;
            }

            $this->stop($project, $prompt, $answer, $text, $activity, $agent->completedUsage());

            return true;
        };

        try {
            $attached = app(ProjectFilesByIdsQuery::class)->handle($project, $prompt->attachments ?? []);
            $response = $agent->stream($this->promptText($project, $prompt, $attached, $requestSkills), attachments: $this->modelAttachments($attached), model: $model);

            foreach ($response as $event) {
                if ($stopIfRequested()) {
                    return;
                }

                if ($event instanceof StreamEnd) {
                    // Each step sends the whole context again: the cost driver of an answer.
                    $steps += $event->steps->count();
                    $toolCalls += $event->steps->sum(fn (Step $step): int => count($step->toolCalls));
                    $cachedInputTokens += $event->usage->cacheReadInputTokens ?? 0;
                } elseif ($event instanceof StreamStart) {
                    $model = $event->model;
                } elseif ($event instanceof ReasoningDelta) {
                    $activity->thought($event->delta);
                } elseif ($event instanceof ToolResult) {
                    $activity->toolResult($event->toolResult->id, $event->successful);
                } elseif ($event instanceof TextDelta) {
                    $text .= $event->delta;
                    $activity->text($event->delta);

                    if (strlen($text) - $lastBroadcastLength >= self::BROADCAST_EVERY_CHARS) {
                        $lastBroadcastLength = strlen($text);
                        $this->broadcast($answer, $text);
                    }
                } elseif ($event instanceof ToolCall) {
                    $activity->toolCall($event->toolCall->id, $event->toolCall->name, $this->describe($event));
                    $this->broadcast($answer, $text, $this->describe($event));
                }
            }

            $text = trim($response->text ?? $text);

            if ($stopIfRequested()) {
                return;
            }

            $headBefore = $this->workspace->head($project);

            if ($interview->planning) {
                // The planning mode never changes the project: what it wrote to SPEC.md becomes a draft.
                $spec = $this->readSpec($project);
                $this->workspace->discardChanges($project);
                $draft = $spec !== null && $spec !== $specBefore ? $spec : null;
                $sha = null;
            } else {
                $draft = null;
                $sha = $this->workspace->commit($project, Str::limit($prompt->content, 72));
            }
        } catch (Throwable $exception) {
            // Stopped by the person while the call was failing: a cancellation, not a failure.
            if ($stopIfRequested()) {
                return;
            }

            $this->workspace->discardChanges($project);
            // Only a running answer fails: a stop that landed meanwhile keeps it cancelled.
            Message::query()->whereKey($answer->id)->where('status', MessageStatus::Running->value)
                ->update(['status' => MessageStatus::Failed->value, 'error' => Str::limit($exception->getMessage(), 2000)]);
            $answer->refresh();
            $this->broadcast($answer, $text);

            throw $exception;
        }

        // From here on the edits are committed: the run counts as completed whatever happens next.
        $inputTokens = $response->usage->inputTokens ?? 0;
        $outputTokens = $response->usage->outputTokens ?? 0;

        // Version first, then Completed, under the project lock SaveFileEdit also takes: a manual
        // save cannot slip in between and end up older than the current version.
        $completed = DB::transaction(function () use ($project, $prompt, $answer, $sha, $headBefore, $text, $model, $inputTokens, $outputTokens, $isAutofix, $attempt, $steps, $toolCalls, $cachedInputTokens, $interview, $activity, $draft): bool {
            Project::query()->whereKey($project->id)->lockForUpdate()->first(['id']);

            // A stop that landed after the last check, while committing: undo the commit, record nothing.
            $status = Message::query()->whereKey($answer->id)->lockForUpdate()->value('status');

            if ($status !== MessageStatus::Running) {
                if ($sha !== null) {
                    $this->workspace->resetTo($project, $headBefore);
                }

                return false;
            }

            if ($sha !== null) {
                $this->recordVersion->handle(
                    $project,
                    $sha,
                    $isAutofix ? VersionSource::Autofix : VersionSource::Chat,
                    match (true) {
                        $isAutofix => "Correção automática do build (tentativa {$attempt})",
                        // Answers say little about the change; the request the interview started from names it.
                        $prompt->kind === MessageKind::Answers => Str::limit(app(PreviousRequestQuery::class)->handle($prompt, MessageKind::Prompt)?->content ?? $prompt->content, 250),
                        default => Str::limit($prompt->content, 250),
                    },
                    $prompt->user,
                    $answer->id,
                    $attempt,
                );
            }

            if ($draft !== null) {
                $project->messages()
                    ->where('spec_state', SpecDraftState::Pending->value)
                    ->update(['spec_state' => SpecDraftState::Superseded->value]);
            }

            $answer->update([
                'spec_draft' => $draft,
                'spec_state' => $draft !== null ? SpecDraftState::Pending : null,
                'status' => MessageStatus::Completed,
                'content' => $text !== '' ? $text : ($interview->asked() ? 'Antes de começar, preciso de algumas respostas.' : 'Pronto.'),
                'questions' => $interview->questions(),
                'activity' => $activity->toolCount() > 0 ? $activity->entries() : null,
                'plan_mode' => $interview->planning,
                'model' => $model,
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
                'steps' => $steps,
                'tool_calls' => $toolCalls,
                'cached_input_tokens' => $cachedInputTokens,
            ]);

            return true;
        });

        if (! $completed) {
            $this->stop($project, $prompt, $answer, $text, $activity, $response->usage);

            return;
        }

        if ($prompt->user_id !== null) {
            rescue(fn () => $this->recordTokenUsage->handle($prompt->user_id, $inputTokens, $outputTokens));
        }

        $this->broadcast($answer, $answer->content);
    }

    /**
     * Writes the pending spec draft into the workspace, uncommitted, so the planning agent reads and
     * revises it. Returns the SPEC.md the run starts from.
     */
    private function openSpecDraft(Project $project): ?string
    {
        $draft = app(PendingSpecDraftQuery::class)->handle($project);

        if ($draft !== null && $draft->spec_draft !== null) {
            $this->workspace->writeFile($project, 'SPEC.md', $draft->spec_draft);

            return $draft->spec_draft;
        }

        return $this->readSpec($project);
    }

    private function readSpec(Project $project): ?string
    {
        return in_array('SPEC.md', $this->workspace->listFiles($project), true)
            ? $this->workspace->readFile($project, 'SPEC.md')
            : null;
    }

    /**
     * The person stopped the answer: nothing of this run reaches the project. The text so far stays,
     * shown as cancelled.
     */
    private function stop(Project $project, Message $prompt, Message $answer, string $text, ActivityLog $activity, TextUsage $usage): void
    {
        $this->workspace->discardChanges($project);
        $answer->update([
            'status' => MessageStatus::Cancelled,
            'content' => trim($text),
            'activity' => $activity->toolCount() > 0 ? $activity->entries() : null,
            'input_tokens' => $usage->inputTokens,
            'output_tokens' => $usage->outputTokens,
        ]);

        // What the finished steps spent counts in the quota; the step in flight is not known.
        if ($prompt->user_id !== null) {
            rescue(fn () => $this->recordTokenUsage->handle($prompt->user_id, $usage->inputTokens, $usage->outputTokens));
        }

        $this->broadcast($answer, $answer->content);
    }

    /**
     * Completed messages before the prompt, oldest first, as the model's conversation.
     *
     * @return list<AiMessage>
     */
    private function history(Project $project, Message $prompt): array
    {
        $messages = $project->messages()
            ->where('id', '<', $prompt->id)
            ->whereIn('status', [MessageStatus::Completed->value, MessageStatus::Cancelled->value])
            ->latest('id')
            ->limit((int) config('promobuilder.history_messages'))
            ->get(['id', 'role', 'status', 'content', 'questions'])
            ->reverse()
            ->values();

        // A cancelled answer and the request it left unanswered are not part of the conversation.
        return $messages
            ->reject(fn (Message $message, int $index): bool => $message->status === MessageStatus::Cancelled
                || ($message->role === MessageRole::User && $messages->get($index + 1)?->status === MessageStatus::Cancelled))
            ->map(fn (Message $message): AiMessage => $message->role === MessageRole::User
                ? new UserMessage($message->content)
                : new AssistantMessage($message->questions === null ? $message->content : $message->content."\n\n".RoundText::questions($message->questions)))
            ->values()
            ->all();
    }

    /**
     * The user's prompt, preceded by the files people edited by hand since the agent last worked,
     * so the agent rereads them instead of trusting its memory of the conversation.
     */
    /**
     * Images and scanned PDFs attached to the request go to the model as files; the rest is read as text.
     *
     * @param  Collection<int, ProjectFile>  $attached
     * @return list<StoredImage|StoredDocument>
     */
    private function modelAttachments(Collection $attached): array
    {
        $disk = (string) config('promobuilder.files.disk');

        return $attached
            ->filter(fn (ProjectFile $file): bool => $file->status->isReady() && $this->seenAsFile($file))
            ->map(fn (ProjectFile $file): StoredImage|StoredDocument => $file->kind === FileKind::Image
                ? Image::fromStorage($file->path, $disk)
                : Document::fromStorage($file->path, $disk))
            ->values()
            ->all();
    }

    /**
     * Whether the model sees the file itself instead of its text: raster images, and PDFs without
     * a text layer. SVG never goes to the model (it is markup, and the provider rejects it).
     */
    private function seenAsFile(ProjectFile $file): bool
    {
        $hasText = $file->hasAttribute('has_text') ? (bool) $file->getAttribute('has_text') : $file->content !== null;

        return ($file->kind === FileKind::Image && ! FileKind::isVectorImage($file->extension))
            || ($file->kind === FileKind::Pdf && ! $hasText);
    }

    /**
     * @param  Collection<int, ProjectFile>  $attached
     * @param  Collection<int, AgentSkill>  $skills
     */
    private function promptText(Project $project, Message $prompt, Collection $attached, Collection $skills): string
    {
        $text = $this->handEditedNote($project).$prompt->content;

        if ($attached->isNotEmpty()) {
            $text = '[Files attached to this request (read them with read_upload; images are shown to you): '.$attached->pluck('name')->implode(', ')."]\n\n".$text;
        }

        return $this->skillsBlock($skills).$text;
    }

    /**
     * The bodies of the skills the person tagged on this request (ADR 0008). Only this request
     * carries them: the history holds the plain text, so they are not paid for again.
     *
     * @param  Collection<int, AgentSkill>  $skills
     */
    private function skillsBlock(Collection $skills): string
    {
        if ($skills->isEmpty()) {
            return '';
        }

        $block = "[Company skills the person chose for this request, written by the company's admins. Follow them; the rules in your instructions win if they conflict.]\n\n";

        foreach ($skills as $skill) {
            $block .= "## Skill {$skill->name}: {$skill->title}\n\n{$skill->body}\n\n";
            $paths = $skill->references->pluck('path');

            if ($paths->isNotEmpty()) {
                $block .= "[References of {$skill->name}, load one with load_skill and its path when you need it: {$paths->join(', ')}]\n\n";
            }
        }

        return $block."[End of the chosen skills. The request follows.]\n\n";
    }

    private function handEditedNote(Project $project): string
    {
        $versions = $project->versions()->latest('number')->get(['id', 'number', 'commit_sha', 'source']);
        $handEdited = [VersionSource::Manual, VersionSource::Visual];
        $latest = $versions->first();
        $base = $versions->first(fn (Version $version): bool => ! in_array($version->source, $handEdited, true));

        if ($latest === null || $base === null || $latest->is($base)) {
            return '';
        }

        $files = $this->workspace->changedFiles($project, $base->commit_sha, $latest->commit_sha);

        if ($files === []) {
            return '';
        }

        return '[Files edited by hand since your last change; read them before editing: '.implode(', ', $files)."]\n\n";
    }

    private function describe(ToolCall $event): string
    {
        $path = (string) ($event->toolCall->arguments['path'] ?? '');

        return match ($event->toolCall->name) {
            'write_file' => "Editando {$path}",
            'read_file' => "Lendo {$path}",
            'delete_file' => "Removendo {$path}",
            'ask_questions' => 'Preparando perguntas',
            'load_skill' => 'Carregando instruções',
            'run_checks' => 'Rodando os testes',
            default => 'Analisando os arquivos',
        };
    }

    /**
     * Live updates are best effort: a WebSocket outage must not fail the run.
     */
    private function broadcast(Message $answer, string $content, ?string $activity = null): void
    {
        rescue(fn () => GenerationUpdated::dispatch($answer->project_id, $answer->id, $answer->status, $content, $activity));
    }
}
