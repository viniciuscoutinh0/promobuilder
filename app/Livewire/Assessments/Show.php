<?php

declare(strict_types=1);

namespace App\Livewire\Assessments;

use App\Actions\Assessments\AnswerAssessmentQuestion;
use App\Actions\Assessments\RetryAssessmentTurn;
use App\Actions\Assessments\StartAssessment;
use App\Data\Chat\GenerationUpdateData;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Events\AssessmentUpdated;
use App\Exceptions\Assessments\AssessmentException;
use App\Models\AiAssessment;
use App\Models\AiAssessmentMessage;
use App\Queries\Assessments\AssessmentsAvailableQuery;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * The person's AI assessment, in a flyout the sidebar mounts on its first opening: the agent interviews them, one question with
 * options at a time, then shows their level and videos.
 */
final class Show extends Component
{
    /** The channel of AssessmentUpdated is the person's own. */
    #[Locked]
    public int $userId;

    /** An answer in the person's own words, instead of an option. */
    #[Validate('required|string|max:2000', as: 'resposta')]
    public string $prompt = '';

    #[Locked]
    public ?int $liveMessageId = null;

    public string $liveContent = '';

    /** The person saw this assessment open: its conclusion, when it comes, is celebrated. */
    #[Locked]
    public bool $awaitingResult = false;

    /** Nothing is read until the person opens the flyout. */
    public bool $open = false;

    /** Read by the thinking indicator (x-chat.thinking); the assessment has no activity line of its own. */
    public ?string $liveActivity = null;

    public function mount(bool $open = false): void
    {
        $this->userId = (int) Auth::id();

        if ($open) {
            $this->openFlyout();
        }
    }

    #[On('open-ai-assessment')]
    public function openFlyout(): void
    {
        abort_unless(app(AssessmentsAvailableQuery::class)->handle(), 404);

        $this->open = true;
        $this->watch($this->assessment?->messages()->latest('id')->first());
        Flux::modal('ai-assessment')->show();
    }

    public function close(): void
    {
        $this->open = false;
    }

    /**
     * The person's latest assessment: the open one, or the result of the last.
     */
    #[Computed]
    public function assessment(): ?AiAssessment
    {
        return Auth::user()->latestAiAssessment()->first();
    }

    /**
     * @return Collection<int, AiAssessmentMessage>
     */
    #[Computed]
    public function messages(): Collection
    {
        return $this->assessment?->messages()->orderBy('id')->get() ?? new Collection;
    }

    /**
     * The agent's turn waiting for an answer: the last message of an open assessment. Its options,
     * if any, can be clicked; the person can always write their own answer.
     */
    #[Computed]
    public function question(): ?AiAssessmentMessage
    {
        $last = $this->messages->last();

        return $this->assessment?->isFinished() === false
            && $last?->role === MessageRole::Assistant
            && $last->status === MessageStatus::Completed ? $last : null;
    }

    public function start(): void
    {
        abort_unless($this->open, 404);

        try {
            $assessment = app(StartAssessment::class)->handle(Auth::user());
        } catch (AssessmentException) {
            Flux::toast('Você já concluiu a sua avaliação.', variant: 'warning');
            unset($this->assessment, $this->messages, $this->question);

            return;
        }

        $this->watch($assessment->messages()->latest('id')->first());
    }

    public function choose(int $index): void
    {
        $option = $this->question?->options[$index] ?? null;

        if ($option !== null) {
            $this->answer($option);
        }
    }

    public function send(): void
    {
        $this->validate();

        if ($this->answer(trim($this->prompt))) {
            $this->prompt = '';
        }
    }

    public function retry(): void
    {
        $this->run(fn (AiAssessment $assessment): AiAssessmentMessage => app(RetryAssessmentTurn::class)->handle($assessment));
    }

    /**
     * @param  array{message_id: int, status: string, content: string, activity?: ?string}  $payload
     */
    #[On(AssessmentUpdated::ON)]
    public function onAssessmentUpdated(array $payload): void
    {
        $update = GenerationUpdateData::fromPayload($payload);
        $this->liveMessageId = $update->messageId;
        $this->liveContent = $update->content;

        if ($update->status->isFinal()) {
            $this->liveMessageId = null;
            unset($this->assessment, $this->messages, $this->question);

            if ($this->awaitingResult && $this->assessment?->isFinished()) {
                $this->awaitingResult = false;

                if ($this->assessment->earnedReward()) {
                    $this->dispatch('nakanos-changed');
                    $this->dispatch('ai-assessment-rewarded');
                }
            }
        }
    }

    public function render(): View
    {
        if (! $this->open) {
            return view('livewire.assessments.show', ['turn' => null, 'step' => 0, 'retryable' => false]);
        }

        $turn = $this->messages->last(fn (AiAssessmentMessage $message): bool => $message->role === MessageRole::Assistant);

        return view('livewire.assessments.show', [
            'turn' => $turn,
            // The question on screen: one more than the answers given.
            'step' => min($this->messages->where('role', MessageRole::User)->count() + 1, AiAssessment::MAX_USER_MESSAGES),
            'retryable' => $this->assessment?->isFinished() === false && $turn === $this->messages->last() && $turn?->isLost() === true,
        ]);
    }

    private function answer(string $text): bool
    {
        return $this->run(fn (AiAssessment $assessment): AiAssessmentMessage => app(AnswerAssessmentQuestion::class)->handle($assessment, $text));
    }

    /**
     * @param  callable(AiAssessment): AiAssessmentMessage  $action
     */
    private function run(callable $action): bool
    {
        $assessment = $this->assessment;

        if ($assessment === null) {
            return false;
        }

        try {
            $this->watch($action($assessment));
        } catch (AssessmentException) {
            Flux::toast('A avaliação mudou enquanto isso. Veja a pergunta atual.', variant: 'warning');
            unset($this->assessment, $this->messages, $this->question);

            return false;
        }

        return true;
    }

    private function watch(?AiAssessmentMessage $answer): void
    {
        $this->liveMessageId = $answer?->id;
        $this->liveContent = '';
        unset($this->assessment, $this->messages, $this->question);
        $this->awaitingResult = $this->assessment?->isFinished() === false;
    }
}
