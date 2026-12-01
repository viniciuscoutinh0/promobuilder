<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Visual\ApplyVisualEdit;
use App\Actions\Visual\AskAiAboutElement;
use App\Actions\Visual\InspectElement;
use App\Data\Visual\VisualElementData;
use App\Data\Visual\VisualTargetData;
use App\Exceptions\Builder\BuilderException;
use App\Exceptions\Chat\DailyQuotaExceeded;
use App\Exceptions\Chat\GenerationInProgress;
use App\Exceptions\Visual\PreviewOutdated;
use App\Exceptions\Visual\VisualEditUnsupported;
use App\Exceptions\Workspace\WorkspaceException;
use App\Models\Project;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Visual Edits panel: the element picked in the preview, its text and classes edited without the
 * AI, or any other change sent to the chat with the element as context.
 */
final class VisualEdit extends Component
{
    #[Locked]
    public Project $project;

    /** data-src of the picked element; null while nothing is picked. */
    #[Locked]
    public ?string $src = null;

    #[Locked]
    public ?int $versionId = null;

    #[Locked]
    public string $tag = '';

    #[Locked]
    public ?string $originalText = null;

    #[Locked]
    public bool $classEditable = false;

    #[Locked]
    public ?string $originalClass = null;

    #[Locked]
    public string $snippet = '';

    public string $text = '';

    public string $className = '';

    public string $instruction = '';

    /**
     * Livewire updates skip mount(): re-check access on every later request.
     */
    public function hydrate(): void
    {
        $this->authorize('view', $this->project);
    }

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;
    }

    /**
     * @param  int  $version  Version number the preview was built from (sent by the element picker).
     */
    #[On('visual-element-selected')]
    public function select(string $src, int $version, InspectElement $inspect): void
    {
        $this->close();

        if (! $this->allowed()) {
            return;
        }

        $target = VisualTargetData::fromSrc($src);

        if ($target === null) {
            Flux::toast('Esse elemento não vem do código do projeto.', variant: 'warning');

            return;
        }

        try {
            $element = $inspect->handle($this->project, $target, $version);
        } catch (PreviewOutdated) {
            Flux::toast('Aguarde o preview terminar de gerar e escolha o elemento de novo.', variant: 'warning');

            return;
        } catch (VisualEditUnsupported|WorkspaceException) {
            Flux::toast('Não encontrei esse elemento no código atual.', variant: 'warning');

            return;
        } catch (BuilderException) {
            Flux::toast('O editor visual está indisponível agora. Tente novamente em instantes.', variant: 'danger');

            return;
        }

        $this->src = $target->src();
        $this->versionId = $element->versionId;
        $this->tag = $element->tag;
        $this->originalText = $element->text;
        $this->classEditable = $element->classEditable;
        $this->originalClass = $element->className;
        $this->snippet = $element->snippet;
        $this->text = $element->text ?? '';
        $this->className = $element->className ?? '';
    }

    public function apply(ApplyVisualEdit $applyEdit): void
    {
        $target = $this->target();

        if ($target === null || ! $this->allowed()) {
            return;
        }

        $this->validate([
            'text' => ['string', 'max:500', 'regex:/^[^\r\n]*$/'],
            'className' => ['string', 'max:1000', 'regex:/^[^"\\\\\r\n]*$/'],
        ], [
            'text.regex' => 'O texto deve ficar em uma linha.',
            'className.regex' => 'As classes não podem ter aspas, barra invertida ou quebra de linha.',
        ]);

        $text = $this->originalText !== null && $this->text !== $this->originalText ? $this->text : null;
        $className = $this->classEditable && trim($this->className) !== ($this->originalClass ?? '') ? trim($this->className) : null;

        if ($text === null && $className === null) {
            $this->close();

            return;
        }

        try {
            $version = $applyEdit->handle($this->project, Auth::user(), $target, (int) $this->versionId, $text, $className);
        } catch (GenerationInProgress) {
            Flux::toast('Aguarde a resposta atual terminar.', variant: 'warning');

            return;
        } catch (PreviewOutdated) {
            Flux::toast('O código mudou desde que você escolheu o elemento. Escolha de novo.', variant: 'warning');
            $this->close();

            return;
        } catch (VisualEditUnsupported) {
            Flux::toast('Essa mudança precisa da IA. Descreva no campo abaixo.', variant: 'warning');

            return;
        } catch (WorkspaceException) {
            Flux::toast('Não consegui salvar a mudança no código.', variant: 'danger');

            return;
        } catch (BuilderException) {
            Flux::toast('O editor visual está indisponível agora. Tente novamente em instantes.', variant: 'danger');

            return;
        }

        $this->close();
        Flux::toast($version === null ? 'Nada mudou.' : "Versão {$version->number} criada. Gerando o preview…");
    }

    public function ask(AskAiAboutElement $askAi): void
    {
        $target = $this->target();

        if ($target === null || ! $this->allowed()) {
            return;
        }

        $this->validate(['instruction' => ['required', 'string', 'max:2000']]);

        $element = new VisualElementData($target, $this->tag, $this->originalText, $this->classEditable, $this->originalClass, $this->snippet);

        try {
            $answer = $askAi->handle($this->project, Auth::user(), $element, trim($this->instruction));
        } catch (GenerationInProgress) {
            Flux::toast('Aguarde a resposta atual terminar.', variant: 'warning');

            return;
        } catch (DailyQuotaExceeded) {
            Flux::toast('Você atingiu o limite diário de uso da IA. Tente novamente amanhã.', variant: 'danger');

            return;
        }

        $this->close();
        $this->dispatch('generation-queued', messageId: $answer->id);
    }

    public function close(): void
    {
        $this->reset('src', 'versionId', 'tag', 'originalText', 'classEditable', 'originalClass', 'snippet', 'text', 'className', 'instruction');
        $this->resetValidation();
    }

    public function render(): View
    {
        return view('livewire.projects.visual-edit');
    }

    private function target(): ?VisualTargetData
    {
        return $this->src === null ? null : VisualTargetData::fromSrc($this->src);
    }

    private function allowed(): bool
    {
        try {
            $this->authorize('update', $this->project);
        } catch (AuthorizationException) {
            Flux::toast('Você só pode visualizar este projeto.', variant: 'danger');

            return false;
        }

        return true;
    }
}
