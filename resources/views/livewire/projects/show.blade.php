<div class="grid h-full min-h-0 grid-cols-1 lg:grid-cols-[minmax(320px,420px)_minmax(0,1fr)]">
    {{-- Chat --}}
    <section class="flex min-h-0 flex-col border-zinc-200 lg:border-e dark:border-zinc-700">
        <div class="flex h-14 shrink-0 items-center justify-between gap-2 border-b border-zinc-200 px-4 dark:border-zinc-700">
            <flux:heading class="truncate">{{ $project->name }}</flux:heading>

            <div class="flex items-center gap-1">
            <livewire:projects.data-access :project="$project" />
            <flux:dropdown position="bottom" align="end">
                <flux:tooltip content="Versões">
                    <flux:button size="sm" variant="ghost" icon="clock" aria-label="Versões" />
                </flux:tooltip>

                <flux:menu class="max-h-96 max-w-md overflow-y-auto">
                    @foreach ($this->versions as $version)
                        <flux:menu.item wire:key="version-{{ $version->id }}"
                            :disabled="! $this->canEdit || $version->id === $project->current_version_id"
                            wire:click="restore({{ $version->id }})"
                            wire:confirm="Restaurar a versão {{ $version->number }}? O código atual continua no histórico.">
                            <div class="flex w-full items-center justify-between gap-3" @if ($version->id === $project->current_version_id) data-current-version @endif>
                                <span class="truncate">v{{ $version->number }} · {{ $version->summary ?? $version->source->label() }}</span>
                                <span class="flex shrink-0 gap-1">
                                    @if ($version->id === $project->current_version_id)
                                        <flux:badge size="sm" color="zinc" icon="check" icon:variant="micro">Atual</flux:badge>
                                    @endif
                                    <flux:badge size="sm" :color="$version->build_status->color()">{{ $version->build_status->label() }}</flux:badge>
                                </span>
                            </div>
                        </flux:menu.item>
                    @endforeach
                </flux:menu>
            </flux:dropdown>
            <livewire:projects.publish :project="$project" />

            </div>
        </div>

        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-4" id="chat-messages"
            x-data="{ ready: false }" x-init="$el.scrollTop = $el.scrollHeight; $nextTick(() => ready = true)"
            x-effect="$wire.liveContent; $nextTick(() => $el.scrollTop = $el.scrollHeight)">
            @forelse ($this->messages as $message)
                <div wire:key="message-{{ $message->id }}" x-data x-init="if (ready) $el.classList.add('t-enter')" @class([
                    'flex',
                    'justify-end' => $message->role === \App\Enums\MessageRole::User,
                ])>
                    @if ($message->kind === \App\Enums\MessageKind::Autofix)
                        <div class="flex w-full items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                            <flux:icon.wrench-screwdriver variant="mini" />
                            <span>Correção automática do build{{ $message->autofix_attempt ? ' · tentativa '.$message->autofix_attempt : '' }}</span>
                        </div>
                    @elseif ($message->kind === \App\Enums\MessageKind::Answers && $message->answers !== null)
                        <div class="max-w-[85%] rounded-2xl bg-zinc-100 px-4 py-2 text-sm text-zinc-800 dark:bg-zinc-700 dark:text-zinc-100">
                            <div class="mb-1 flex items-center gap-1.5 font-medium"><flux:icon.check-circle variant="mini" /> Respostas</div>
                            <p class="whitespace-pre-line">{{ \Illuminate\Support\Str::after($message->content, "Respostas:\n") }}</p>
                        </div>
                    @elseif ($message->role === \App\Enums\MessageRole::User)
                        <div class="max-w-[85%] rounded-2xl bg-zinc-100 px-4 py-2 text-sm whitespace-pre-line text-zinc-800 dark:bg-zinc-700 dark:text-zinc-100">{{ $message->content }}</div>
                    @elseif ($message->status === \App\Enums\MessageStatus::Failed)
                        <div class="w-[85%]">
                            <flux:callout variant="danger" icon="exclamation-triangle"
                                heading="Não consegui concluir este pedido. Tente reformular ou envie novamente." />
                        </div>
                    @elseif (! $message->status->isFinal())
                        <div class="max-w-[85%] min-w-0 space-y-2 text-sm text-zinc-700 dark:text-zinc-200">
                            <p class="whitespace-pre-line empty:hidden" wire:ignore x-data="streamText"
                                x-effect="sync($wire.liveMessageId === {{ $message->id }} ? $wire.liveContent : '')"></p>
                            <x-chat.thinking :message="$message" :live="$message->status->label()"
                                :label="$liveMessageId === $message->id && $liveActivity ? $liveActivity : $message->status->label()" />
                        </div>
                    @elseif ($message->questions !== null)
                        <x-chat.questionnaire :message="$message" :interactive="$this->canEdit && $this->openRoundId === $message->id" />
                    @elseif ($message->plan_mode && $message->status === \App\Enums\MessageStatus::Completed)
                        <div class="w-full space-y-3 rounded-2xl border border-zinc-200 p-4 dark:border-zinc-700">
                            <div class="flex items-center gap-1.5 text-sm font-medium text-zinc-900 dark:text-white"><flux:icon.document-text variant="mini" /> Spec do app</div>
                            <p class="text-sm whitespace-pre-line text-zinc-700 dark:text-zinc-200">{{ $message->content }}</p>
                            @if ($this->canEdit && $this->specReadyId === $message->id)
                                <div class="flex justify-end gap-2">
                                    <flux:button size="sm" icon="pencil-square" wire:click="editSpec">Editar spec</flux:button>
                                    <flux:button size="sm" variant="primary" icon="sparkles" wire:click="buildFromSpec">Gerar app</flux:button>
                                </div>
                            @endif
                        </div>
                    @else
                        <div class="max-w-[85%] space-y-1">
                            <p class="text-sm whitespace-pre-line text-zinc-700 dark:text-zinc-200">{{ $message->content }}</p>
                            @if ($this->canEdit)
                                @php($vote = $this->myFeedback->get($message->id)?->rating)
                                <div class="flex gap-1">
                                    <flux:button size="xs" square :variant="$vote === \App\Enums\FeedbackRating::Up ? 'filled' : 'subtle'"
                                        icon="hand-thumb-up" icon:variant="mini"
                                        wire:click="rate({{ $message->id }}, 'up')"
                                        aria-label="Resposta boa" aria-pressed="{{ $vote === \App\Enums\FeedbackRating::Up ? 'true' : 'false' }}" />
                                    <flux:button size="xs" square :variant="$vote === \App\Enums\FeedbackRating::Down ? 'filled' : 'subtle'"
                                        icon="hand-thumb-down" icon:variant="mini"
                                        wire:click="rate({{ $message->id }}, 'down')"
                                        aria-label="Resposta ruim" aria-pressed="{{ $vote === \App\Enums\FeedbackRating::Down ? 'true' : 'false' }}" />
                                </div>
                            @endif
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

        @if ($this->canEdit && ! $this->isGenerating && $this->currentVersion?->build_status === \App\Enums\BuildStatus::Failed)
            <div class="border-t border-zinc-200 p-3 dark:border-zinc-700">
                <flux:callout variant="warning" icon="exclamation-triangle" heading="O build da versão {{ $this->currentVersion->number }} falhou.">
                    <x-slot name="actions">
                        <flux:button size="sm" wire:click="fixBuild" icon="wrench-screwdriver">Corrigir</flux:button>
                    </x-slot>
                </flux:callout>
            </div>
        @endif

        @if ($this->canEdit)
            <div class="border-t border-zinc-200 p-3 dark:border-zinc-700" wire:ignore x-data="{ error: null }"
                x-on:message.window="if ($event.origin === @js($previewOrigin) && $event.data?.type === 'promobuilder:runtime-error') error = $event.data"
                x-show="error" x-cloak>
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

        <div class="border-t border-zinc-200 p-3 dark:border-zinc-700">
            @if ($this->canEdit)
                <form wire:submit="send">
                    <flux:composer class="t-beam" :data-beam-active="$this->isGenerating" wire:model="prompt" rows="2" max-rows="8" submit="enter"
                        placeholder="Peça uma mudança…" :disabled="$this->isGenerating">
                        <x-slot name="actionsLeading">
                            <flux:field variant="inline" class="ml-1">
                                <flux:switch wire:model="planMode" :disabled="$this->isGenerating || $this->openRoundId !== null" />
                                <flux:label class="text-sm" title="O agente faz perguntas e escreve o SPEC.md antes de gerar código.">Planejar</flux:label>
                            </flux:field>
                        </x-slot>
                        <x-slot name="actionsTrailing">
                            <flux:button type="submit" size="sm" variant="primary" icon="paper-airplane" :disabled="$this->isGenerating" />
                        </x-slot>
                    </flux:composer>
                    <flux:error name="prompt" />
                </form>
            @else
                <flux:text size="sm" class="text-center">Você tem acesso somente para visualizar este projeto.</flux:text>
            @endif
        </div>
    </section>

    {{-- Preview and code --}}
    <section class="hidden min-h-0 flex-col bg-zinc-100 lg:flex dark:bg-zinc-900"
        x-data="{
            base: @js($previewBaseUrl),
            origin: @js($previewOrigin),
            tab: 'preview',
            visual: false,
            built: @js($this->hasBuiltPreview),
            fresh: false,
            setVisual(on) {
                this.visual = on;
                this.$refs.frame.contentWindow?.postMessage({ type: 'promobuilder:visual-mode', enabled: on }, this.origin);
            },
        }"
        x-on:preview-reload.window="fresh = true; $refs.frame.src = base + '/?t=' + Date.now()"
        x-on:code-saved.window="setTimeout(() => $refs.frame.src = base + '/?t=' + Date.now(), 0)"
        x-on:message.window="
            if ($event.origin !== origin || $event.source !== $refs.frame.contentWindow) return;
            if ($event.data?.type === 'promobuilder:ready') setVisual(visual);
            if ($event.data?.type === 'promobuilder:element-selected' && visual) $wire.$dispatch('visual-element-selected', { src: String($event.data.src), version: Number($event.data.version) || 0 });
        ">
        <div class="flex h-14 shrink-0 items-center gap-2 border-b border-zinc-200 bg-white px-3 dark:border-zinc-700 dark:bg-zinc-800">
            <flux:button.group>
                <flux:button size="sm" icon="eye" x-bind:variant="tab === 'preview' ? 'primary' : 'outline'" x-on:click="tab = 'preview'">Preview</flux:button>
                <flux:button size="sm" icon="code-bracket" x-bind:variant="tab === 'code' ? 'primary' : 'outline'" x-on:click="tab = 'code'">Código</flux:button>
                @if ($this->canSeeData)
                    <flux:button size="sm" icon="circle-stack" x-bind:variant="tab === 'database' ? 'primary' : 'outline'" x-on:click="tab = 'database'">Banco</flux:button>
                @endif
            </flux:button.group>
            <template x-if="tab === 'preview'">
                <div class="flex min-w-0 items-center gap-2">
                    <flux:button size="sm" variant="ghost" icon="arrow-path" x-on:click="$refs.frame.src = base + '/?t=' + Date.now()" aria-label="Recarregar preview" />
                    @if ($this->canEdit)
                        <flux:button size="sm" icon="cursor-arrow-rays" x-bind:variant="visual ? 'primary' : 'ghost'" x-on:click="setVisual(! visual)">Editar visualmente</flux:button>
                    @endif
                    <flux:text size="sm" class="truncate">{{ $previewBaseUrl }}</flux:text>
                </div>
            </template>
        </div>
        <div class="relative min-h-0 flex-1 p-3" x-show="tab === 'preview'">
            @if ($this->canEdit)
                <livewire:projects.visual-edit :project="$project" />
            @endif
            @if ($this->isBuilding)
                <div class="t-build-bar" role="status" aria-label="Gerando o preview"></div>
            @endif
            <div class="h-full" wire:ignore>
                {{-- Skeleton until the first build; afterwards a new build crosses into view (docs/design.md, "Movimento e ícones"). --}}
                <div @class(['t-skel h-full', 'is-revealed' => $this->hasBuiltPreview]) x-bind:class="{ 'is-revealed': built }">
                    <div class="t-skel-skeleton is-pulsing flex flex-col gap-4 rounded-lg border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-800" aria-hidden="true">
                        <div class="h-6 w-1/3 rounded-md bg-zinc-200 dark:bg-zinc-700"></div>
                        <div class="flex flex-1 gap-4">
                            <div class="hidden w-40 rounded-md bg-zinc-100 xl:block dark:bg-zinc-700/60"></div>
                            <div class="flex flex-1 flex-col gap-3">
                                <div class="h-24 rounded-md bg-zinc-100 dark:bg-zinc-700/60"></div>
                                <div class="h-4 w-3/4 rounded-md bg-zinc-100 dark:bg-zinc-700/60"></div>
                                <div class="h-4 w-1/2 rounded-md bg-zinc-100 dark:bg-zinc-700/60"></div>
                                <div class="flex-1 rounded-md bg-zinc-100 dark:bg-zinc-700/60"></div>
                            </div>
                        </div>
                    </div>
                    <div class="t-skel-content">
                        <iframe x-ref="frame" src="{{ $previewEntryUrl }}" title="Preview do projeto"
                            x-on:load="if (fresh) { fresh = false; built = true; $el.classList.remove('t-preview-in'); void $el.offsetWidth; $el.classList.add('t-preview-in') }"
                            class="h-full w-full rounded-lg border border-zinc-200 bg-white dark:border-zinc-700"
                            sandbox="allow-scripts allow-same-origin allow-forms allow-popups allow-modals allow-downloads"></iframe>
                    </div>
                </div>
            </div>
        </div>
        <div class="min-h-0 flex-1" x-show="tab === 'code'" x-cloak>
            <livewire:projects.code :project="$project" lazy />
        </div>
        @if ($this->canSeeData)
            <div class="min-h-0 flex-1" x-show="tab === 'database'" x-cloak>
                <livewire:projects.database :project="$project" lazy />
            </div>
        @endif
    </section>

    @if ($this->canEdit)
        <flux:modal name="answer-feedback" class="w-full max-w-md">
            <form wire:submit="saveFeedback" class="space-y-5">
                <div>
                    <flux:heading size="lg">O que não deu certo?</flux:heading>
                    <flux:text class="mt-1">Seu retorno ajuda a IA a não repetir o problema neste projeto.</flux:text>
                </div>

                <flux:radio.group wire:model="feedback.reason" label="Motivo">
                    @foreach ($feedbackReasons as $reason)
                        <flux:radio :value="$reason->value" :label="$reason->label()" />
                    @endforeach
                </flux:radio.group>

                <flux:textarea wire:model="feedback.comment" label="Comentário (opcional)" rows="3"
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
                <flux:heading size="lg">Editar spec</flux:heading>
                <flux:text class="mt-1">O SPEC.md em markdown. Salvar cria uma nova versão do projeto.</flux:text>
            </div>
            <flux:textarea wire:model="specDraft" rows="18" class="font-mono text-sm" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Salvar spec</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
