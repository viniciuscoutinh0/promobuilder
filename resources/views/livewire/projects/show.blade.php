<div class="h-full">
{{-- Chat and canvas; the modals stay outside the grid so they never take a row of it. --}}
<div class="grid h-full min-h-0 grid-cols-1 lg:grid-cols-[minmax(320px,420px)_minmax(0,1fr)]">
    {{-- Chat --}}
    <section class="flex min-h-0 flex-col">
        <div class="flex h-14 shrink-0 items-center justify-between gap-2 px-3">
            <flux:dropdown position="bottom" align="start" class="min-w-0">
                <flux:button variant="ghost" size="sm" icon:trailing="chevron-down" class="max-w-full min-w-0 justify-start! font-semibold! [&>span]:min-w-0 [&>span]:truncate" aria-label="Menu do projeto">
                    <span class="min-w-0 truncate" title="{{ $project->name }}">{{ $project->name }}</span>
                </flux:button>
                <flux:menu>
                    <flux:menu.item icon="arrow-left" :href="route('projects.index')" wire:navigate>Projetos</flux:menu.item>
                    <flux:menu.separator />
                    @if ($this->canEdit)
                        <flux:modal.trigger name="project-rename">
                            <flux:menu.item icon="pencil">Renomear</flux:menu.item>
                        </flux:modal.trigger>
                    @endif
                    <flux:menu.item icon="circle-stack" x-on:click="$flux.modal('data-access').show()">Dados da empresa</flux:menu.item>
                </flux:menu>
            </flux:dropdown>

            <div class="flex shrink-0 items-center gap-1">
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
                            <flux:icon.wrench-screwdriver variant="mini" class="size-4 shrink-0" />
                            <span>{{ \App\Models\Message::AUTOFIX_TITLE }}{{ $message->autofix_attempt ? ' · tentativa '.$message->autofix_attempt : '' }}</span>
                        </div>
                    @elseif ($message->kind === \App\Enums\MessageKind::Answers && $message->answers !== null && ($round = $this->messages->get($loop->index - 1))?->questions !== null)
                        <x-chat.answers :questions="$round->questions" :answers="$message->answers" />
                    @elseif ($message->role === \App\Enums\MessageRole::User)
                        <div class="flex max-w-[85%] flex-col items-end gap-1.5">
                            <div class="rounded-2xl bg-zinc-100 px-4 py-2 text-sm whitespace-pre-line text-zinc-800 dark:bg-zinc-700 dark:text-zinc-100">{{ $message->content }}</div>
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
                    @elseif ($message->isCancelledAnswer())
                        <div wire:key="cancelled-{{ $message->id }}" class="max-w-[85%] space-y-2">
                            @if (trim($message->content) !== '')
                                <x-chat.markdown :text="$message->content" class="opacity-60" />
                            @endif
                            <div class="flex items-center gap-2">
                                <flux:badge size="sm" color="zinc" icon="stop" icon:variant="micro">Cancelada</flux:badge>
                                @if ($this->canEdit && $this->retryableAnswerId === $message->id)
                                    <flux:button size="xs" variant="ghost" wire:click="retry({{ $message->id }})">
                                        <flux:icon.arrow-path variant="mini" class="size-4" />
                                        Refazer o pedido
                                    </flux:button>
                                @endif
                            </div>
                        </div>
                    @elseif ($message->status === \App\Enums\MessageStatus::Failed)
                        <div class="w-[85%]">
                            <flux:callout variant="danger" icon="exclamation-triangle"
                                heading="Não consegui concluir este pedido. Tente reformular ou envie novamente.">
                                @if ($this->canEdit && $this->retryableAnswerId === $message->id)
                                    <x-slot name="actions">
                                        <flux:button size="sm" icon="arrow-path" wire:click="retry({{ $message->id }})">Refazer o pedido</flux:button>
                                    </x-slot>
                                @endif
                            </flux:callout>
                        </div>
                    @elseif (! $message->status->isFinal())
                        {{-- Keyed apart from the finished answer: Livewire must not reuse this wire:ignore block for it. --}}
                        <div wire:key="running-{{ $message->id }}" class="max-w-[85%] min-w-0 space-y-2 text-sm text-zinc-700 dark:text-zinc-200">
                            <p class="whitespace-pre-line empty:hidden" wire:ignore x-data="streamText"
                                x-effect="sync($wire.liveMessageId === {{ $message->id }} ? $wire.liveContent : '')"></p>
                            <x-chat.thinking :message="$message" :live="$message->status->label()"
                                :label="$liveMessageId === $message->id && $liveActivity ? $liveActivity : $message->status->label()" />
                        </div>
                    @elseif ($message->questions !== null)
                        <x-chat.questionnaire :message="$message" :interactive="$this->canEdit && $this->openRoundId === $message->id" />
                    @elseif ($message->plan_mode && $message->status === \App\Enums\MessageStatus::Completed)
                        <x-chat.spec-card :message="$message" :actionable="$this->canEdit && $this->specReadyId === $message->id" />
                    @else
                        <div wire:key="answer-{{ $message->id }}" class="max-w-[85%] space-y-2">
                            <x-chat.activity :message="$message" />
                            <x-chat.markdown :text="$message->content" />
                            <x-chat.answer-actions :message="$message" :can-edit="$this->canEdit"
                                :vote="$this->canEdit ? $this->myFeedback->get($message->id)?->rating : null"
                                :can-retry="$this->retryableAnswerId === $message->id" />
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
                x-on:message.window="if ($event.origin === @js($previewOrigin) && $event.data?.type === 'promobuilder:runtime-error') error = $event.data"
                x-show="error" x-cloak
                x-transition:enter="motion-safe:transition-[opacity,translate,filter] motion-safe:duration-(--duration-slow) motion-safe:ease-(--ease-smooth-out)" x-transition:enter-start="opacity-0 motion-safe:translate-y-(--distance-base) motion-safe:blur-(--blur-small)" x-transition:enter-end="opacity-100 translate-y-0 blur-none"
                x-transition:leave="motion-safe:transition-opacity motion-safe:duration-(--duration-medium) motion-safe:ease-(--ease-smooth-out)" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0">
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

        <div class="p-3">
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
                                            <span class="t-think" role="status"><span class="t-think-sizer" aria-hidden="true">· {{ $file->status->label() }}…</span><span class="t-think-text" data-text="· {{ $file->status->label() }}…">· {{ $file->status->label() }}…</span></span>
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
                    <x-chat.composer attachable :skills="$this->skillPicker" class="t-beam" :data-beam-active="$this->isGenerating" placeholder="Peça uma mudança…"
                        :busy="$this->isGenerating" :send-disabled="$this->attachmentsPending" :plan-disabled="$this->openRoundId !== null">
                        <x-slot name="menu">
                            <flux:menu.item icon="circle-stack" x-on:click="$flux.modal('data-access').show()">Dados da empresa</flux:menu.item>
                            @if ($this->specReadyId !== null)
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
    </section>

    {{-- Preview and code --}}
    <section class="hidden min-h-0 flex-col lg:flex"
        x-data="{
            base: @js($previewBaseUrl),
            origin: @js($previewOrigin),
            tab: 'preview',
            path: '/',
            go() {
                this.path = '/' + this.path.trim().replace(/^\/+/, '');
                this.load(this.base + this.path);
            },
            visual: false,
            built: @js($this->hasBuiltPreview),
            {{-- Two frames: a new page loads in the hidden one and crosses over the visible one when ready. --}}
            active: 0,
            frame() { return this.$refs['frame' + this.active]; },
            load(url) {
                const next = 1 - this.active;
                const incoming = this.$refs['frame' + next];
                incoming.onload = () => {
                    incoming.onload = null;
                    this.active = next;
                    this.built = true;
                    // After the reveal (--reveal-dur) has finished, with a margin.
                    const reveal = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--reveal-dur')) || 400;
                    setTimeout(() => { this.$refs['frame' + (1 - next)].src = 'about:blank'; }, reveal + 100);
                };
                incoming.src = url;
            },
            fresh(path) { return this.base + path + (path.includes('?') ? '&' : '?') + 't=' + Date.now(); },
            setVisual(on) {
                this.visual = on;
                this.frame().contentWindow?.postMessage({ type: 'promobuilder:visual-mode', enabled: on }, this.origin);
            },
        }"
        x-on:preview-reload.window="load(fresh(path))"
        x-on:code-saved.window="setTimeout(() => load(fresh(path)), 0)"
        x-on:message.window="
            if ($event.origin !== origin || ! [$refs.frame0.contentWindow, $refs.frame1.contentWindow].includes($event.source)) return;
            if ($event.data?.type === 'promobuilder:ready') $event.source.postMessage({ type: 'promobuilder:visual-mode', enabled: visual }, origin);
            if ($event.data?.type === 'promobuilder:element-selected' && visual && $event.source === frame().contentWindow) $wire.$dispatch('visual-element-selected', { src: String($event.data.src), version: Number($event.data.version) || 0 });
        ">
        <div class="flex h-14 shrink-0 items-center gap-2 px-2">
            <div class="flex items-center gap-0.5 rounded-lg bg-zinc-200/70 p-0.5 dark:bg-zinc-800">
                <flux:tooltip content="Preview">
                    <flux:button size="sm" square icon="eye" aria-label="Preview" variant="subtle" x-bind:class="tab === 'preview' && 'bg-white! text-zinc-900! shadow-xs dark:bg-zinc-600! dark:text-white!'" x-bind:aria-pressed="tab === 'preview'" x-on:click="tab = 'preview'" />
                </flux:tooltip>
                <flux:tooltip content="Código">
                    <flux:button size="sm" square icon="code-bracket" aria-label="Código" variant="subtle" x-bind:class="tab === 'code' && 'bg-white! text-zinc-900! shadow-xs dark:bg-zinc-600! dark:text-white!'" x-bind:aria-pressed="tab === 'code'" x-on:click="tab = 'code'" />
                </flux:tooltip>
                <flux:tooltip content="Arquivos">
                    <flux:button size="sm" square icon="paper-clip" aria-label="Arquivos" variant="subtle" x-bind:class="tab === 'files' && 'bg-white! text-zinc-900! shadow-xs dark:bg-zinc-600! dark:text-white!'" x-bind:aria-pressed="tab === 'files'" x-on:click="tab = 'files'" />
                </flux:tooltip>
                <flux:tooltip content="Habilidades">
                    <flux:button size="sm" square icon="sparkles" aria-label="Habilidades" variant="subtle" x-bind:class="tab === 'skills' && 'bg-white! text-zinc-900! shadow-xs dark:bg-zinc-600! dark:text-white!'" x-bind:aria-pressed="tab === 'skills'" x-on:click="tab = 'skills'" />
                </flux:tooltip>
                @if ($this->canSeeData)
                    <flux:tooltip content="Banco">
                        <flux:button size="sm" square icon="circle-stack" aria-label="Banco" variant="subtle" x-bind:class="tab === 'database' && 'bg-white! text-zinc-900! shadow-xs dark:bg-zinc-600! dark:text-white!'" x-bind:aria-pressed="tab === 'database'" x-on:click="tab = 'database'" />
                    </flux:tooltip>
                @endif
            </div>

            <div class="mx-auto flex min-w-0 max-w-md flex-1 items-center gap-1" x-show="tab === 'preview'">
                @if ($this->canEdit)
                    <flux:tooltip content="Editar visualmente">
                        <flux:button size="sm" square icon="cursor-arrow-rays" aria-label="Editar visualmente" variant="ghost" x-bind:class="visual && 'bg-accent! text-accent-foreground!'" x-bind:aria-pressed="visual" x-on:click="setVisual(! visual)" />
                    </flux:tooltip>
                @endif
                <form class="min-w-0 flex-1" x-on:submit.prevent="go()">
                    <flux:input size="sm" x-model="path" aria-label="Endereço da página" spellcheck="false" class:input="font-mono text-xs">
                        <x-slot name="iconLeading">
                            <flux:button size="xs" variant="subtle" square class="-ms-1" aria-label="Recarregar preview"
                                x-on:click="load(fresh(path))">
                                <flux:icon.arrow-path variant="mini" class="size-4" />
                            </flux:button>
                        </x-slot>
                        <x-slot name="iconTrailing">
                            <flux:button size="xs" variant="subtle" square class="-me-1" aria-label="Abrir em nova aba" x-on:click="window.open(base + path, '_blank', 'noopener')">
                                <flux:icon.arrow-top-right-on-square variant="mini" class="size-4" />
                            </flux:button>
                        </x-slot>
                    </flux:input>
                </form>
            </div>

            <div class="ms-auto">
                <livewire:projects.publish :project="$project" />
            </div>
        </div>

        <div data-canvas-panel class="mx-2 mb-2 flex min-h-0 flex-1 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
        <div class="relative min-h-0 flex-1" x-show="tab === 'preview'">
            @if ($this->canEdit)
                <livewire:projects.visual-edit :project="$project" />
            @endif
            @if ($this->isBuilding)
                <div class="t-build-bar" role="status" aria-label="Gerando o preview"></div>
            @endif
            <div class="h-full" wire:ignore>
                {{-- Skeleton until the first build; afterwards a new build crosses into view (docs/design.md, "Movimento e ícones"). --}}
                <div @class(['t-skel h-full', 'is-revealed' => $this->hasBuiltPreview]) x-bind:class="{ 'is-revealed': built }">
                    <div class="t-skel-skeleton is-pulsing flex flex-col gap-4 bg-white p-6 dark:bg-zinc-800" aria-hidden="true">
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
                        @foreach ([0, 1] as $index)
                            <iframe x-ref="frame{{ $index }}" @if ($index === 0) src="{{ $previewEntryUrl }}" @endif title="Preview do projeto"
                                @class(['t-preview-frame bg-white', 'is-active' => $index === 0]) x-bind:class="{ 'is-active': active === {{ $index }} }"
                                x-bind:inert="active !== {{ $index }}" x-bind:aria-hidden="active !== {{ $index }} ? 'true' : 'false'"
                                sandbox="allow-scripts allow-same-origin allow-forms allow-popups allow-modals allow-downloads"></iframe>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
        <div class="min-h-0 flex-1" x-show="tab === 'code'" x-cloak>
            <livewire:projects.code :project="$project" lazy />
        </div>
        <div class="min-h-0 flex-1" x-show="tab === 'files'" x-cloak>
            <livewire:projects.files :project="$project" lazy />
        </div>
        <div class="min-h-0 flex-1" x-show="tab === 'skills'" x-cloak>
            <livewire:projects.skills :project="$project" lazy />
        </div>
        @if ($this->canSeeData)
            <div class="min-h-0 flex-1" x-show="tab === 'database'" x-cloak>
                <livewire:projects.database :project="$project" lazy />
            </div>
        @endif
        </div>
    </section>

</div>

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

    @if ($this->canEdit)
        <flux:modal name="project-rename" class="w-full max-w-md">
            <form wire:submit="rename" class="space-y-5">
                <div>
                    <flux:heading size="lg">Renomear projeto</flux:heading>
                    <flux:text class="mt-1">O endereço do projeto não muda.</flux:text>
                </div>
                <flux:input wire:model="newName" label="Nome" maxlength="80" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">Salvar</flux:button>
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
