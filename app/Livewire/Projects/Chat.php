<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Autofix\StartAutofix;
use App\Actions\Autofix\StartRuntimeFix;
use App\Actions\Chat\AnswerQuestions;
use App\Actions\Chat\BuildFromSpec;
use App\Actions\Chat\CancelGeneration;
use App\Actions\Chat\CancelInterview;
use App\Actions\Chat\DiscardSpecDraft;
use App\Actions\Chat\RetryAnswer;
use App\Actions\Chat\SendTypedRequest;
use App\Actions\Chat\UpdateSpecDraft;
use App\Actions\Feedback\RateAnswer;
use App\Actions\Feedback\RemoveAnswerRating;
use App\Data\Chat\ConversationData;
use App\Data\Chat\GenerationUpdateData;
use App\Enums\FeedbackRating;
use App\Enums\FeedbackReason;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\ProjectFileStatus;
use App\Events\GenerationUpdated;
use App\Events\VersionUpdated;
use App\Exceptions\Feedback\CannotRateMessage;
use App\Exceptions\Skills\SkillNotAvailable;
use App\Exceptions\Skills\TooManyMessageSkills;
use App\Livewire\Concerns\AuthorizesProject;
use App\Livewire\Concerns\StoresProjectUploads;
use App\Livewire\Concerns\TagsSkills;
use App\Livewire\Concerns\ToastsChatRefusals;
use App\Livewire\Forms\AnswerFeedbackForm;
use App\Models\AgentSkill;
use App\Models\Message;
use App\Models\MessageFeedback;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\Version;
use App\Queries\Files\ProjectFilesByIdsQuery;
use App\Queries\Skills\SkillPickerQuery;
use App\Rules\ProjectFileUpload;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The chat panel of a project: the conversation, the composer, the interview, the spec draft and
 * the feedback on answers.
 */
final class Chat extends Component
{
    use AuthorizesProject;
    use StoresProjectUploads;
    use TagsSkills;
    use ToastsChatRefusals;
    use WithFileUploads;

    #[Locked]
    public Project $project;

    /**
     * Planning mode for the next request (switch in the composer).
     */
    public bool $planMode = false;

    /**
     * SPEC.md being edited in the spec modal.
     */
    public string $specDraft = '';

    #[Validate('required|string|max:4000')]
    public string $prompt = '';

    /**
     * Files picked or pasted into the chat, kept as project files as soon as they finish uploading.
     *
     * @var list<TemporaryUploadedFile>
     */
    public array $pendingUploads = [];

    /**
     * Project files attached to the next request (docs/design.md, "Arquivos do projeto").
     *
     * @var list<int>
     */
    #[Locked]
    public array $attachedFileIds = [];

    /**
     * Text and activity of the answer being streamed right now.
     */
    public ?int $liveMessageId = null;

    public string $liveContent = '';

    public ?string $liveActivity = null;

    /**
     * The answer whose thumbs down is being explained in the feedback modal.
     */
    #[Locked]
    public ?int $feedbackMessageId = null;

    public AnswerFeedbackForm $feedback;

    public function mount(Project $project): void
    {
        $this->project = $project;
        // The first request of a new project starts with an interview (docs/design.md, "Entrevista e spec").
        $this->planMode = ! $project->messages()->where('role', MessageRole::User->value)->exists();
    }

    #[Computed]
    public function conversation(): ConversationData
    {
        return new ConversationData($this->project->messages()->with('user')->oldest('id')->get());
    }

    #[Computed]
    public function canEdit(): bool
    {
        return Auth::user()->can('update', $this->project);
    }

    /**
     * The current person's votes on this project's answers, by message id.
     *
     * @return Collection<int, MessageFeedback>
     */
    #[Computed]
    public function myFeedback(): Collection
    {
        return MessageFeedback::query()
            ->where('user_id', Auth::id())
            ->whereIn('message_id', $this->project->messages()->select('id'))
            ->get(['id', 'message_id', 'rating'])
            ->keyBy('message_id');
    }

    /**
     * Thumbs up or down on an answer; the same thumb again removes the vote. A thumbs down opens
     * the modal that asks why.
     */
    public function rate(int $messageId, string $rating): void
    {
        if (! $this->allowed('update')) {
            return;
        }

        $answer = $this->project->messages()->find($messageId);
        $rating = FeedbackRating::tryFrom($rating);

        if ($answer === null || $rating === null) {
            return;
        }

        if ($this->myFeedback->get($answer->id)?->rating === $rating) {
            app(RemoveAnswerRating::class)->handle($answer, Auth::user());
            unset($this->myFeedback);

            return;
        }

        try {
            app(RateAnswer::class)->handle($answer, Auth::user(), $rating);
        } catch (CannotRateMessage) {
            return;
        }

        unset($this->myFeedback);

        if ($rating === FeedbackRating::Down) {
            $this->feedback->reset();
            $this->feedbackMessageId = $answer->id;
            Flux::modal('answer-feedback')->show();
        }
    }

    public function saveFeedback(): void
    {
        if (! $this->canEdit || $this->feedbackMessageId === null) {
            return;
        }

        $this->feedback->validate();
        $answer = $this->project->messages()->find($this->feedbackMessageId);

        if ($answer !== null) {
            try {
                app(RateAnswer::class)->handle(
                    $answer,
                    Auth::user(),
                    FeedbackRating::Down,
                    FeedbackReason::tryFrom($this->feedback->reason),
                    $this->feedback->comment,
                );
            } catch (CannotRateMessage) {
                // The answer changed meanwhile; nothing to explain anymore.
            }
        }

        $this->feedbackMessageId = null;
        $this->feedback->reset();
        unset($this->myFeedback);
        Flux::modal('answer-feedback')->close();
        Flux::toast('Obrigado pelo retorno.');
    }

    /**
     * @param  array<string, array{options?: mixed, other?: mixed}>  $answers  By question id.
     */
    public function answerQuestions(int $messageId, array $answers): void
    {
        if (! $this->allowed('update')) {
            return;
        }

        $round = $this->project->messages()->findOrFail($messageId);
        $this->watch($this->orToastRefusal(fn (): Message => app(AnswerQuestions::class)->handle($round, Auth::user(), $answers)));
    }

    /**
     * Closes the open round without building anything (docs/design.md, "Cancelar respostas e aprovar a spec").
     */
    public function cancelInterview(int $messageId): void
    {
        $round = $this->conversation->openRound();

        if (! $this->allowed('update') || $round?->id !== $messageId) {
            return;
        }

        app(CancelInterview::class)->handle($round);
        unset($this->conversation);
    }

    /**
     * Skips the rest of the interview: the agent assumes the recommended options and builds. A round
     * that revises a pending draft accepts that draft first.
     */
    public function skipQuestions(int $messageId): void
    {
        if (! $this->allowed('update') || $this->conversation->openRound()?->id !== $messageId) {
            return;
        }

        $this->watch($this->orToastRefusal(fn (): Message => app(BuildFromSpec::class)->handle($this->project, Auth::user(), $this->conversation->pendingDraft(), skippingQuestions: true)));
    }

    /**
     * Approves the pending draft as the project's SPEC.md and builds the app from it (ADR 0006).
     */
    public function approveSpec(): void
    {
        $draft = $this->conversation->pendingDraft();

        if ($draft === null || ! $this->allowed('update')) {
            return;
        }

        $this->watch($this->orToastRefusal(fn (): Message => app(BuildFromSpec::class)->handle($this->project, Auth::user(), $draft)));
    }

    public function discardSpec(): void
    {
        $draft = $this->conversation->pendingDraft();

        if ($draft !== null && $this->allowed('update')) {
            app(DiscardSpecDraft::class)->handle($draft);
            unset($this->conversation);
        }
    }

    public function editSpec(): void
    {
        $draft = $this->conversation->pendingDraft();

        if ($draft === null || ! $this->allowed('update')) {
            return;
        }

        $this->specDraft = (string) $draft->spec_draft;
        Flux::modal('spec-editor')->show();
    }

    /**
     * Saves the edited draft. Only the draft changes; the project waits for the approval.
     */
    public function saveSpec(): void
    {
        $draft = $this->conversation->pendingDraft();

        if ($draft === null || ! $this->allowed('update')) {
            return;
        }

        $saved = $this->orToastRefusal(function () use ($draft): bool {
            app(UpdateSpecDraft::class)->handle($draft, $this->specDraft);

            return true;
        });

        if ($saved === true) {
            unset($this->conversation);
            Flux::modal('spec-editor')->close();
            Flux::toast('Rascunho da spec salvo.');
        }
    }

    /**
     * Sends the request of the last answer again, as a new request on top of the current version.
     */
    public function retry(int $answerId): void
    {
        $answer = $this->conversation->retryable();

        if (! $this->allowed('update') || $answer?->id !== $answerId) {
            return;
        }

        $this->watch($this->orToastRefusal(fn (): ?Message => app(RetryAnswer::class)->handle($answer, Auth::user())));
    }

    /**
     * Stops the answer being generated (docs/design.md, "Cancelar respostas e aprovar a spec").
     */
    public function stop(): void
    {
        if (! $this->allowed('update')) {
            return;
        }

        $answer = $this->conversation->activeAnswer();

        if ($answer !== null && app(CancelGeneration::class)->handle($answer)) {
            $this->liveMessageId = null;
            $this->liveActivity = null;
            unset($this->conversation);
        }
    }

    /**
     * @return Collection<int, ProjectFile>
     */
    #[Computed]
    public function attachedFiles(): Collection
    {
        return app(ProjectFilesByIdsQuery::class)->handle($this->project, $this->attachedFileIds);
    }

    /**
     * Whether an attached file is still being read: the chips refresh and sending waits.
     */
    #[Computed]
    public function attachmentsPending(): bool
    {
        return $this->attachedFiles->contains(fn (ProjectFile $file): bool => $file->status === ProjectFileStatus::Processing);
    }

    /**
     * The files the requests in the chat attached, keyed by id.
     *
     * @return Collection<int, ProjectFile>
     */
    #[Computed]
    public function messageFiles(): Collection
    {
        $ids = $this->conversation->messages->flatMap(fn (Message $message): array => $message->attachments ?? [])->unique()->values()->all();

        return app(ProjectFilesByIdsQuery::class)->handle($this->project, $ids);
    }

    /**
     * Skills tagged on the sent requests, by id, also turned off ones. A deleted one is missing.
     *
     * @return Collection<int, AgentSkill>
     */
    #[Computed]
    public function messageSkills(): Collection
    {
        $ids = $this->conversation->messages->flatMap(fn (Message $message): array => $message->skills ?? [])->unique()->values()->all();

        return $ids === [] ? new Collection : AgentSkill::query()->whereKey($ids)->get(['id', 'title'])->keyBy('id');
    }

    public function updatedPendingUploads(): void
    {
        if (! $this->allowed('update')) {
            $this->pendingUploads = [];

            return;
        }

        $this->validate(['pendingUploads.*' => ProjectFileUpload::rules()]);

        $this->attachedFileIds = [...$this->attachedFileIds, ...$this->storeUploads($this->project, $this->pendingUploads)];
        $this->pendingUploads = [];
        unset($this->attachedFiles);
    }

    /**
     * Takes a file off the next request. It stays in the project's files.
     */
    public function detach(int $fileId): void
    {
        if (! $this->allowed('update')) {
            return;
        }

        $this->attachedFileIds = array_values(array_filter($this->attachedFileIds, fn (int $id): bool => $id !== $fileId));
        unset($this->attachedFiles);
    }

    public function send(): void
    {
        if (! $this->allowed('update')) {
            return;
        }

        $this->validate();

        // The agent must get the attached files' text: wait until they are read.
        if ($this->attachedFiles->contains(fn (ProjectFile $file): bool => $file->status !== ProjectFileStatus::Ready)) {
            Flux::toast('Aguarde os anexos ficarem prontos, ou tire o que falhou.', variant: 'warning');

            return;
        }

        try {
            $answer = $this->orToastRefusal(fn (): Message => app(SendTypedRequest::class)->handle(
                $this->project,
                Auth::user(),
                trim($this->prompt),
                $this->planMode,
                $this->attachedFileIds,
                $this->skillIds,
            ));
        } catch (SkillNotAvailable|TooManyMessageSkills) {
            $this->forgetUnavailableSkills();

            return;
        }

        if ($answer !== null) {
            $this->prompt = '';
            $this->planMode = false;
            $this->attachedFileIds = [];
            $this->skillIds = [];
            unset($this->attachedFiles, $this->taggedSkills);
        }

        $this->watch($answer);
    }

    /**
     * A prompt queued elsewhere on the page (Visual Edits): stream its answer here.
     */
    #[On('generation-queued')]
    public function watchQueued(int $messageId): void
    {
        $answer = $this->project->messages()->find($messageId);

        if ($answer !== null) {
            $this->watch($answer);
        }
    }

    /**
     * Reads the conversation again and, for a new answer, streams it here.
     */
    private function watch(?Message $answer): void
    {
        unset($this->conversation);

        if ($answer !== null) {
            $this->liveMessageId = $answer->id;
            $this->liveContent = '';
            $this->liveActivity = MessageStatus::Pending->label();
        }
    }

    /**
     * The version whose failed build the chat offers to fix.
     */
    #[Computed]
    public function currentVersion(): ?Version
    {
        return $this->project->currentVersion()->first();
    }

    /**
     * The preview posts uncaught errors to the platform (script injected by the builder).
     */
    public function fixRuntimeError(string $message, string $stack = ''): void
    {
        if ($this->allowed('update')) {
            $this->watch($this->orToastRefusal(fn (): Message => app(StartRuntimeFix::class)->handle($this->project, Auth::user(), $message, $stack)));
        }
    }

    public function fixBuild(): void
    {
        if (! $this->allowed('update')) {
            return;
        }

        $version = $this->currentVersion;
        $answer = $version === null ? null : app(StartAutofix::class)->requested($version, Auth::user());

        if ($answer === null) {
            Flux::toast('Não foi possível iniciar a correção agora. Tente novamente em instantes.', variant: 'warning');

            return;
        }

        $this->watch($answer);
    }

    /**
     * @param  array{message_id: int, status: string, content: string, activity?: ?string}  $payload
     */
    #[On(GenerationUpdated::ON)]
    public function onGenerationUpdated(array $payload): void
    {
        $update = GenerationUpdateData::fromPayload($payload);
        $this->liveMessageId = $update->messageId;
        $this->liveContent = $update->content;
        $this->liveActivity = $update->activity ?? $this->liveActivity;

        if ($update->status->isFinal()) {
            $this->liveMessageId = null;
            $this->liveActivity = null;
            unset($this->conversation, $this->currentVersion);
        }
    }

    /**
     * A build ended or started: the failed-build callout and the fixes in the chat follow it.
     */
    #[On(VersionUpdated::ON)]
    public function onVersionUpdated(): void
    {
        $this->project->refresh();
        unset($this->conversation, $this->currentVersion);
    }

    /**
     * @return array{catalog: list<array{id: int, title: string, description: string, author: ?string, active: bool}>, platform: list<array{name: string, description: string}>}
     */
    #[Computed]
    public function skillPicker(): array
    {
        return app(SkillPickerQuery::class)->handle(Auth::user(), $this->project);
    }

    public function render(): View
    {
        $conversation = $this->conversation;

        return view('livewire.projects.chat', [
            'conversation' => $conversation,
            'openRoundId' => $conversation->openRound()?->id,
            'pendingDraftId' => $conversation->pendingDraft()?->id,
            'retryableId' => $conversation->retryable()?->id,
            'busy' => $conversation->isBusy(),
            'feedbackReasons' => FeedbackReason::cases(),
        ]);
    }
}
