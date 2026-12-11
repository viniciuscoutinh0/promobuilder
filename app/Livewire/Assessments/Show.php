<?php

declare(strict_types=1);

namespace App\Livewire\Assessments;

use App\Actions\Assessments\SendAssessmentMessage;
use App\Actions\Assessments\StartAssessment;
use App\Data\Chat\GenerationUpdateData;
use App\Events\AssessmentUpdated;
use App\Exceptions\Assessments\AssessmentBusy;
use App\Exceptions\Assessments\AssessmentFinished;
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
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * The person's AI assessment: a chat outside any project, then its level and videos.
 */
#[Title('Aprender IA')]
final class Show extends Component
{
    /** The channel of AssessmentUpdated is the person's own. */
    #[Locked]
    public int $userId;

    #[Validate('required|string|max:2000', as: 'mensagem')]
    public string $prompt = '';

    #[Locked]
    public ?int $liveMessageId = null;

    public string $liveContent = '';

    public function mount(): void
    {
        abort_unless(app(AssessmentsAvailableQuery::class)->handle(), 404);

        $this->userId = (int) Auth::id();
    }

    /**
     * The person's latest assessment: the open one, or the result of the last.
     */
    #[Computed]
    public function assessment(): ?AiAssessment
    {
        return AiAssessment::query()->where('user_id', $this->userId)->latest('id')->first();
    }

    /**
     * @return Collection<int, AiAssessmentMessage>
     */
    #[Computed]
    public function messages(): Collection
    {
        return $this->assessment?->messages()->orderBy('id')->get() ?? new Collection;
    }

    public function send(): void
    {
        $this->validate();

        try {
            $answer = app(SendAssessmentMessage::class)->handle(Auth::user(), trim($this->prompt));
        } catch (AssessmentBusy) {
            Flux::toast('Aguarde a resposta antes de mandar outra mensagem.', variant: 'warning');

            return;
        } catch (AssessmentFinished) {
            Flux::toast('Esta avaliação terminou. Comece outra para refazer.', variant: 'warning');

            return;
        }

        $this->prompt = '';
        $this->liveMessageId = $answer->id;
        $this->liveContent = '';
        unset($this->assessment, $this->messages);
    }

    public function restart(): void
    {
        app(StartAssessment::class)->handle(Auth::user());
        unset($this->assessment, $this->messages);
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
            unset($this->assessment, $this->messages);
        }
    }

    public function render(): View
    {
        return view('livewire.assessments.show', [
            'busy' => $this->messages->contains(fn (AiAssessmentMessage $message): bool => ! $message->status->isFinal()
                && $message->updated_at->isAfter(now()->subMinutes(SendAssessmentMessage::STALE_AFTER_MINUTES))),
        ]);
    }
}
