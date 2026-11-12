<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Chat\SendMessage;
use App\Actions\Preview\IssuePreviewCode;
use App\Actions\Versions\RestoreVersion;
use App\Enums\MessageStatus;
use App\Exceptions\Chat\DailyQuotaExceeded;
use App\Exceptions\Chat\GenerationInProgress;
use App\Models\Message;
use App\Models\Project;
use App\Models\Version;
use App\Services\Preview\PreviewUrl;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Validate;
use Livewire\Component;

final class Show extends Component
{
    #[Locked]
    public Project $project;

    #[Validate('required|string|max:4000')]
    public string $prompt = '';

    /**
     * Preview entry URL, issued once: re-issuing per render would reload the iframe.
     */
    #[Locked]
    public string $previewEntryUrl = '';

    #[Locked]
    public string $previewBaseUrl = '';

    /**
     * Text and activity of the answer being streamed right now.
     */
    public ?int $liveMessageId = null;

    public string $liveContent = '';

    public ?string $liveActivity = null;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);

        $this->project = $project;
        $previewUrl = app(PreviewUrl::class);
        $this->previewBaseUrl = $previewUrl->base($project);
        $this->previewEntryUrl = $previewUrl->entry($project, app(IssuePreviewCode::class)->handle($project, Auth::user()));
    }

    /**
     * Livewire updates skip the route middleware: a member removed while the page is open must
     * stop receiving project data.
     */
    public function hydrate(): void
    {
        $this->authorize('view', $this->project);
    }

    /**
     * @return Collection<int, Message>
     */
    #[Computed]
    public function messages(): Collection
    {
        return $this->project->messages()->with('user')->oldest('id')->get();
    }

    /**
     * @return Collection<int, Version>
     */
    #[Computed]
    public function versions(): Collection
    {
        return $this->project->versions()->latest('number')->limit(50)->get();
    }

    #[Computed]
    public function canEdit(): bool
    {
        return Auth::user()->can('update', $this->project);
    }

    #[Computed]
    public function isGenerating(): bool
    {
        return $this->messages->contains(fn (Message $message): bool => ! $message->status->isFinal());
    }

    public function send(): void
    {
        try {
            $this->authorize('update', $this->project);
        } catch (AuthorizationException) {
            Flux::toast('Você só pode visualizar este projeto.', variant: 'danger');

            return;
        }

        $this->validate();

        try {
            $answer = app(SendMessage::class)->handle($this->project, Auth::user(), trim($this->prompt));
        } catch (GenerationInProgress) {
            Flux::toast('Aguarde a resposta atual terminar.', variant: 'warning');

            return;
        } catch (DailyQuotaExceeded) {
            Flux::toast('Você atingiu o limite diário de uso da IA. Tente novamente amanhã.', variant: 'danger');

            return;
        }

        $this->prompt = '';
        $this->liveMessageId = $answer->id;
        $this->liveContent = '';
        $this->liveActivity = 'Na fila';
        unset($this->messages);
    }

    public function restore(int $versionId): void
    {
        try {
            $this->authorize('update', $this->project);
        } catch (AuthorizationException) {
            Flux::toast('Você só pode visualizar este projeto.', variant: 'danger');

            return;
        }

        $version = $this->project->versions()->findOrFail($versionId);

        try {
            $restored = app(RestoreVersion::class)->handle($version, Auth::user());
        } catch (GenerationInProgress) {
            Flux::toast('Aguarde a resposta atual terminar.', variant: 'warning');

            return;
        }

        unset($this->versions);
        Flux::toast("Versão {$version->number} restaurada como versão {$restored->number}.");
    }

    /**
     * @param  array{message_id: int, status: string, content: string, activity: ?string}  $payload
     */
    #[On('echo-private:projects.{project.id},.generation.updated')]
    public function onGenerationUpdated(array $payload): void
    {
        $this->liveMessageId = $payload['message_id'];
        $this->liveContent = $payload['content'];
        $this->liveActivity = $payload['activity'] ?? $this->liveActivity;

        if (MessageStatus::from($payload['status'])->isFinal()) {
            $this->liveMessageId = null;
            $this->liveActivity = null;
            unset($this->messages, $this->versions);
        }
    }

    /**
     * @param  array{version_id: int, number: int, build_status: string}  $payload
     */
    #[On('echo-private:projects.{project.id},.version.updated')]
    public function onVersionUpdated(array $payload): void
    {
        unset($this->versions);

        if ($payload['build_status'] === 'succeeded') {
            $this->dispatch('preview-reload');
        }
    }

    public function render(): View
    {
        return view('livewire.projects.show')->title($this->project->name);
    }
}
