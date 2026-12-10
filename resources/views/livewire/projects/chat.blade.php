<div class="flex min-h-0 flex-1 flex-col">
    <div class="min-h-0 flex-1 space-y-4 overflow-y-auto overscroll-contain p-4" id="chat-messages"
        x-data="{ ready: false }" x-init="$el.scrollTop = $el.scrollHeight; $nextTick(() => ready = true)"
        x-effect="$wire.liveContent; $nextTick(() => $el.scrollTop = $el.scrollHeight)">
        @forelse ($conversation->messages as $message)
            <div wire:key="message-{{ $message->id }}" x-data x-init="if (ready) $el.classList.add('t-enter')" @class([
                'flex',
                'justify-end' => $message->role === \App\Enums\MessageRole::User,
            ])>
                @php($presentation = $conversation->presentation($message))
                @if ($presentation === \App\Enums\MessagePresentation::Autofix)
                    <div class="flex w-full items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                        <flux:icon.wrench-screwdriver variant="mini" class="size-4 shrink-0" />
                        <span>{{ \App\Models\Message::AUTOFIX_TITLE }}{{ $message->autofix_attempt ? ' · tentativa '.$message->autofix_attempt : '' }}</span>
                    </div>
                @elseif ($presentation === \App\Enums\MessagePresentation::SentAnswers)
                    <x-chat.answers :questions="$conversation->roundOf($message)->questions" :answers="$message->answers" />
                @elseif ($presentation === \App\Enums\MessagePresentation::Request)
                    <div class="flex max-w-[85%] min-w-0 flex-col items-end gap-1.5">
                        <div class="max-w-full rounded-2xl bg-zinc-100 px-4 py-2 text-sm whitespace-pre-line wrap-anywhere text-zinc-800 dark:bg-zinc-700 dark:text-zinc-100">{{ $message->content }}</div>
                        @if ($message->attachments)
                            <div class="flex flex-wrap justify-end gap-1.5">
                                @foreach ($message->attachments as $fileId)
                                    @php($file = $this->messageFiles->get($fileId))
                                    @if ($file !== null)
                                        <flux:badge size="sm" color="zinc" :icon="$file->kind->icon()" icon:variant="micro" wire:key="message-{{ $message->id }}-file-{{ $file->id }}">
                                            <span class="max-w-40 truncate">{{ $file->name }}</span>
                                        </flux:badge>
                                    @else
                                        <flux:badge size="sm" color="zinc" icon="trash" icon:variant="micro">Arquivo removido</flux:badge>
                                    @endif
                                @endforeach
                            </div>
                        @endif
                        @if ($message->skills)
                            <div class="flex flex-wrap justify-end gap-1.5">
                                @foreach ($message->skills as $skillId)
                                    @php($skill = $this->messageSkills->get($skillId))
                                    <flux:badge size="sm" :color="$skill ? 'accent' : 'zinc'" icon="sparkles" icon:variant="micro" wire:key="message-{{ $message->id }}-skill-{{ $skillId }}">
                                        <span class="max-w-40 truncate">{{ $skill?->title ?? 'Habilidade removida' }}</span>
                                    </flux:badge>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @elseif ($presentation === \App\Enums\MessagePresentation::Cancelled)
                    <div wire:key="cancelled-{{ $message->id }}" class="max-w-[85%] space-y-2">
                        @if (trim($message->content) !== '')
                            <x-chat.markdown :text="$message->content" class="opacity-60" />
                        @endif
                        <div class="flex items-center gap-2">
                            <flux:badge size="sm" color="zinc" icon="stop" icon:variant="micro">Cancelada</flux:badge>
                            @if ($this->canEdit && $retryableId === $message->id)
                                <flux:button size="xs" variant="ghost" wire:click="retry({{ $message->id }})">
                                    <flux:icon.arrow-path variant="mini" class="size-4" />
                                    Refazer o pedido
                                </flux:button>
                            @endif
                        </div>
                    </div>
                @elseif ($presentation === \App\Enums\MessagePresentation::Failed)
                    <div class="w-[85%]">
                        <flux:callout variant="danger" icon="exclamation-triangle"
                            heading="Não consegui concluir este pedido. Tente reformular ou envie novamente.">
                            @if ($this->canEdit && $retryableId === $message->id)
                                <x-slot name="actions">
                                    <flux:button size="sm" icon="arrow-path" wire:click="retry({{ $message->id }})">Refazer o pedido</flux:button>
                                </x-slot>
                            @endif
                        </flux:callout>
                    </div>
                @elseif ($presentation === \App\Enums\MessagePresentation::Running)
                    {{-- Keyed apart from the finished answer: Livewire must not reuse this wire:ignore block for it. --}}
                    <div wire:key="running-{{ $message->id }}" class="max-w-[85%] min-w-0 space-y-2 text-sm text-zinc-700 dark:text-zinc-200">
                        <p class="whitespace-pre-line empty:hidden" wire:ignore x-data="streamText"
                            x-effect="sync($wire.liveMessageId === {{ $message->id }} ? $wire.liveContent : '')"></p>
                        <x-chat.thinking :message="$message" :live="$message->status->label()"
                            :label="$liveMessageId === $message->id && $liveActivity ? $liveActivity : $message->status->label()" />
                    </div>
                @elseif ($presentation === \App\Enums\MessagePresentation::Questions)
                    <x-chat.questionnaire :message="$message" :interactive="$this->canEdit && $openRoundId === $message->id" />
                @elseif ($presentation === \App\Enums\MessagePresentation::SpecDraft)
                    <x-chat.spec-card :message="$message" :kind="$project->kind" :actionable="$this->canEdit && $pendingDraftId === $message->id" />
                @else
                    <div wire:key="answer-{{ $message->id }}" class="max-w-[85%] space-y-2">
                        <x-chat.activity :message="$message" />
                        <x-chat.markdown :text="$message->content" />
                        <x-chat.answer-actions :message="$message" :can-edit="$this->canEdit" :nakanos="$message->nakanos_charged === null ? null : (int) $message->nakanos_charged"
                            :vote="$this->canEdit ? $this->myFeedback->get($message->id)?->rating : null"
                            :can-retry="$retryableId === $message->id" />
                    </div>
                @endif
            </div>
        @empty
            <div class="py-12 text-center">
                <flux:heading>Comece a conversa</flux:heading>
                <flux:text class="mt-1">Descreva a tela ou a funcionalidade que você quer.</flux:text>
            </div>
        @endforelse
    </div>

    @if ($this->canEdit && ! $this->aiConfigured)
        <div class="px-3 pt-3">
            <flux:callout variant="warning" icon="exclamation-triangle" heading="A IA ainda não foi configurada.">
                <flux:callout.text>Os pedidos não serão respondidos até um administrador escolher o modelo do agente.</flux:callout.text>
            </flux:callout>
        </div>
    @endif

    @if ($this->canEdit && ! $busy && $this->currentVersion?->build_status === \App\Enums\BuildStatus::Failed)
        <div class="px-3 pt-3">
            <flux:callout variant="warning" icon="exclamation-triangle" heading="O build da versão {{ $this->currentVersion->number }} falhou.">
                <x-slot name="actions">
                    <flux:button size="sm" wire:click="fixBuild" icon="wrench-screwdriver">Corrigir</flux:button>
                </x-slot>
            </flux:callout>
        </div>
    @endif

    @if ($this->canEdit)
        <div class="px-3 pt-3" wire:ignore x-data="{ error: null }"
            x-on:message.window="if ($event.origin === @js(\App\Enums\HostKind::Preview->origin($project)) && $event.data?.type === 'promobuilder:runtime-error') error = $event.data"
            x-show="error" x-cloak
            x-transition:enter="motion-safe:transition-[opacity,translate,filter] motion-safe:duration-(--duration-fast) motion-safe:ease-(--ease-smooth-out)" x-transition:enter-start="opacity-0 motion-safe:translate-y-(--distance-base) motion-safe:blur-(--blur-small)" x-transition:enter-end="opacity-100 translate-y-0 blur-none"
            x-transition:leave="motion-safe:transition-opacity motion-safe:duration-(--duration-quick) motion-safe:ease-(--ease-smooth-out)" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0">
            <flux:callout variant="danger" icon="bug-ant">
                <flux:callout.heading>O preview encontrou um erro</flux:callout.heading>
                <flux:callout.text><span class="line-clamp-2 font-mono text-xs" x-text="error?.message"></span></flux:callout.text>
                <x-slot name="actions">
                    <flux:button size="sm" icon="wrench-screwdriver" x-on:click="$wire.fixRuntimeError(error.message, error.stack ?? ''); error = null">Corrigir</flux:button>
                    <flux:button size="sm" variant="ghost" x-on:click="error = null">Ignorar</flux:button>
                </x-slot>
            </flux:callout>
        </div>
    @endif

    {{-- The composer is the bottom edge on phones: keep it above the home indicator. --}}
    <div class="p-3 pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))]">
        @if ($this->canEdit)
            <form wire:submit="send">
                @if ($this->attachedFiles->isNotEmpty())
                    <div class="mb-2 flex flex-wrap gap-1.5" data-attachments @if ($this->attachmentsPending) wire:poll.2s @endif>
                        @foreach ($this->attachedFiles as $file)
                            <flux:badge size="sm" :color="$file->status->isReady() ? 'zinc' : $file->status->color()"
                                :icon="$file->status->isProcessing() ? 'arrow-path' : $file->kind->icon()" icon:variant="micro"
                                class="t-enter" wire:key="attached-{{ $file->id }}" :title="$file->status->isFailed() ? 'Não foi possível ler o arquivo' : null">
                                <span class="max-w-40 truncate">{{ $file->name }}</span>
                                @unless ($file->status->isReady())
                                    @if ($file->status->isProcessing())
                                        <x-thinking-text role="status" :text="'· '.$file->status->label().'…'" />
                                    @else
                                        <span>· {{ $file->status->label() }}</span>
                                    @endif
                                @endunless
                                <flux:badge.close wire:click="detach({{ $file->id }})" aria-label="Tirar {{ $file->name }} do pedido" />
                            </flux:badge>
                        @endforeach
                    </div>
                    <x-files.privacy-notice class="mb-2" />
                @endif
                <x-chat.skill-tags :skills="$this->taggedSkills" />
                <x-chat.composer attachable :skills="$this->skillPicker" class="t-beam" :data-beam-active="$busy" placeholder="Peça uma mudança…"
                    :busy="$busy" :send-disabled="$this->attachmentsPending" :plan-disabled="$openRoundId !== null">
                    <x-slot name="menu">
                        <flux:menu.item icon="circle-stack" x-on:click="$dispatch('project-section', { section: '{{ App\Enums\ProjectSection::CompanyData->value }}' })">{{ App\Livewire\Projects\DataAccess::TITLE }}</flux:menu.item>
                        @if ($pendingDraftId !== null)
                            <flux:menu.item icon="document-text" wire:click="editSpec">Editar spec</flux:menu.item>
                        @endif
                    </x-slot>
                </x-chat.composer>
                <flux:error name="prompt" />
            </form>
        @else
            <flux:text size="sm" class="text-center">Você tem acesso somente para visualizar este projeto.</flux:text>
        @endif
    </div>

@if ($this->canEdit)
    <flux:modal name="answer-feedback" class="w-full max-w-md">
        <form wire:submit="saveFeedback" class="space-y-5">
            <div>
                <flux:heading size="lg">O que não deu certo?</flux:heading>
                <flux:text class="mt-1">Seu retorno ajuda a IA a não repetir o problema neste projeto.</flux:text>
            </div>

            <flux:radio.group wire:model="feedback.reason" label="Motivo" badge="Opcional">
                @foreach ($feedbackReasons as $reason)
                    <flux:radio :value="$reason->value" :label="$reason->label()" />
                @endforeach
            </flux:radio.group>

            <flux:textarea wire:model="feedback.comment" label="Comentário" badge="Opcional" rows="3"
                placeholder="Ex.: o botão salvar não funciona no celular" maxlength="1000" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Pular</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Enviar</flux:button>
            </div>
        </form>
    </flux:modal>
@endif

    <flux:modal name="spec-editor" class="w-full max-w-3xl">
        <form wire:submit="saveSpec" class="space-y-4">
            <div>
                <flux:heading size="lg">Editar rascunho da spec</flux:heading>
                <flux:text class="mt-1">Em markdown. Salvar muda só o rascunho; o projeto muda quando você aprovar.</flux:text>
            </div>
            <flux:textarea wire:model="specDraft" rows="18" class="font-mono text-sm" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Salvar rascunho</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
