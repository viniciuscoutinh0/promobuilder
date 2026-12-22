@php
    $turn = $this->turn;
    $entries = $answer->activity ?? [];
    $stepNumber = 0;
    $seconds = $answer->finished_at === null ? null : $answer->created_at->diffInSeconds($answer->finished_at);
@endphp

<div class="mx-auto max-w-7xl space-y-6 p-6">
    <div class="space-y-2">
        <flux:breadcrumbs>
            <flux:breadcrumbs.item :href="route('admin.chats.index', ['filters' => ['project' => $turn->projectId]])" wire:navigate>Análise dos chats</flux:breadcrumbs.item>
            <flux:breadcrumbs.item>Turno #{{ $turn->id }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>
        <div class="flex flex-wrap items-center gap-2">
            <flux:heading size="xl" class="min-w-0 wrap-anywhere">{{ $turn->projectName }}</flux:heading>
            <flux:badge size="sm" :color="$turn->kind->color()">{{ $turn->kindLabel() }}</flux:badge>
            <flux:badge size="sm" :color="$turn->status->color()">{{ $turn->status->label() }}</flux:badge>
        </div>
        <flux:text>
            {{ $turn->userName ?? 'Plataforma' }} · <x-datetime :value="$turn->createdAt" />
            ·
            @if ($turn->projectDeleted)
                Projeto excluído
            @else
                <flux:link :href="route('projects.show', $turn->projectSlug)" wire:navigate>Abrir o projeto</flux:link>
            @endif
        </flux:text>
    </div>

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                <flux:card size="sm" body="inset" variant="soft" class="flex flex-col">
                    <flux:card.header><flux:card.heading class="truncate" title="Custo">Custo</flux:card.heading></flux:card.header>
                    <flux:card.body class="flex-1 space-y-1">
                        <flux:heading size="xl"><x-usd :value="$turn->cost" /></flux:heading>
                        @if ($turn->nakanos !== null)
                            <flux:text size="sm"><x-count :n="$turn->nakanos" one="nakano" many="nakanos" /></flux:text>
                        @endif
                    </flux:card.body>
                </flux:card>
                <flux:card size="sm" body="inset" variant="soft" class="flex flex-col">
                    <flux:card.header><flux:card.heading class="truncate" title="Modelo">Modelo</flux:card.heading></flux:card.header>
                    <flux:card.body class="flex-1 space-y-1">
                        <div class="truncate font-mono text-sm" title="{{ $turn->model }}">{{ $turn->model ?? '—' }}</div>
                        <flux:text size="sm">{{ $turn->providerName ?? '—' }}</flux:text>
                    </flux:card.body>
                </flux:card>
                <flux:card size="sm" body="inset" variant="soft" class="flex flex-col">
                    <flux:card.header><flux:card.heading class="truncate" title="Passos e ferramentas">Passos e ferramentas</flux:card.heading></flux:card.header>
                    <flux:card.body class="flex-1 space-y-1">
                        <flux:heading size="xl" class="tabular-nums">{{ $turn->steps ?? '—' }} <span class="text-base font-normal text-zinc-500">/ {{ $turn->toolCalls ?? '—' }}</span></flux:heading>
                    </flux:card.body>
                </flux:card>
                <flux:card size="sm" body="inset" variant="soft" class="flex flex-col">
                    <flux:card.header><flux:card.heading class="truncate" title="Duração">Duração</flux:card.heading></flux:card.header>
                    <flux:card.body class="flex-1 space-y-1">
                        <flux:heading size="xl" class="tabular-nums">{{ $seconds === null ? '—' : \Carbon\CarbonInterval::seconds((int) $seconds)->cascade()->forHumans(short: true) }}</flux:heading>
                    </flux:card.body>
                </flux:card>
            </div>

            <flux:card size="sm" body="inset" variant="soft" class="flex flex-col">
                <flux:card.header><flux:card.heading>Tokens</flux:card.heading></flux:card.header>
                <flux:card.body>
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-1 text-sm sm:grid-cols-5">
                        <div><dt class="text-zinc-500">Input</dt><dd><x-tokens :n="$turn->inputTokens" /></dd></div>
                        <div><dt class="text-zinc-500">Cache lido</dt><dd><x-tokens :n="$turn->cacheReadTokens ?? 0" /></dd></div>
                        <div><dt class="text-zinc-500">Cache escrito</dt><dd><x-tokens :n="$turn->cacheWriteTokens ?? 0" /></dd></div>
                        <div><dt class="text-zinc-500">Output</dt><dd><x-tokens :n="$turn->outputTokens" /></dd></div>
                        <div><dt class="text-zinc-500">Raciocínio</dt><dd>@if ($turn->reasoningTokens === null) <span class="text-zinc-400">—</span> @else <x-tokens :n="$turn->reasoningTokens" /> @endif</dd></div>
                    </dl>
                </flux:card.body>
            </flux:card>

            <flux:card size="sm" body="inset" variant="soft" class="flex flex-col">
                <flux:card.header><flux:card.heading>Pedido</flux:card.heading></flux:card.header>
                <flux:card.body class="space-y-3">
                    <div class="text-sm whitespace-pre-line wrap-anywhere">{{ $turn->request ?? 'Sem pedido antes desta resposta.' }}</div>
                    @if ($this->attachments->isNotEmpty() || $answer->skillsUsed->isNotEmpty())
                        <div class="flex flex-wrap gap-1">
                            @foreach ($answer->skillsUsed as $skill)
                                <flux:badge size="sm" color="accent" icon="sparkles" icon:variant="micro" wire:key="skill-{{ $skill->id }}">{{ $skill->title }}</flux:badge>
                            @endforeach
                            @foreach ($this->attachments as $file)
                                <flux:badge size="sm" icon="paper-clip" icon:variant="micro" wire:key="file-{{ $file->id }}">{{ $file->name }}</flux:badge>
                            @endforeach
                        </div>
                    @endif
                </flux:card.body>
            </flux:card>

            @if ($this->toolCounts !== [])
                <section class="space-y-2">
                    <flux:heading>Ferramentas</flux:heading>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($this->toolCounts as $tool)
                            <flux:badge size="sm" :color="$tool['failed'] > 0 ? 'red' : 'zinc'" wire:key="tool-{{ $tool['name'] }}">
                                <span class="font-mono">{{ $tool['name'] }}</span>&nbsp;×{{ $tool['calls'] }}{{ $tool['failed'] > 0 ? ' · '.$tool['failed'].' com falha' : '' }}
                            </flux:badge>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="space-y-2">
                <flux:heading>Como o agente atuou</flux:heading>
                @if ($entries === [])
                    <flux:text>Sem atividade registrada.</flux:text>
                @else
                    <ol class="space-y-3 border-s border-zinc-200 ps-4 dark:border-zinc-700">
                        @foreach ($entries as $index => $entry)
                            <li wire:key="entry-{{ $index }}" class="relative">
                                @if ($entry['type'] === \App\Enums\ActivityEntryType::Step->value)
                                    @php($stepNumber++)
                                @endif
                                <x-chat.activity-entry :entry="$entry" detailed :step="$stepNumber" />
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>

            <flux:card size="sm" body="inset" variant="soft">
                <flux:card.header><flux:card.heading>Resposta</flux:card.heading></flux:card.header>
                <flux:card.body class="space-y-3">
                    @if ($answer->error)
                        <flux:callout variant="danger" icon="exclamation-triangle" heading="Erro">
                            <flux:callout.text><span class="font-mono text-xs wrap-anywhere">{{ $answer->error }}</span></flux:callout.text>
                        </flux:callout>
                    @endif
                    @if (filled($answer->content))
                        <x-chat.markdown :text="$answer->content" />
                    @else
                        <flux:text>Sem texto.</flux:text>
                    @endif
                </flux:card.body>
            </flux:card>
        </div>

        <aside class="min-w-0 space-y-2 lg:sticky lg:top-6 lg:self-start">
            <div class="flex items-baseline justify-between gap-2">
                <flux:heading>Histórico do chat</flux:heading>
                <flux:text size="sm"><x-count :n="$this->history->count()" one="turno" many="turnos" /></flux:text>
            </div>
            <flux:text size="sm">Total do projeto: <x-usd :value="$this->projectCost" empty="sem preço" class="font-medium text-zinc-800 dark:text-white" /></flux:text>
            <ol class="max-h-[70dvh] space-y-1 overflow-y-auto overscroll-contain pe-1">
                @foreach ($this->history as $item)
                    <li wire:key="history-{{ $item->id }}">
                        <a href="{{ route('admin.chats.show', $item->id) }}" wire:navigate
                            @class([
                                'block rounded-lg px-2 py-1.5 text-sm transition-colors ease-[ease]',
                                'bg-zinc-100 dark:bg-zinc-800' => $item->id === $turn->id,
                                'hover:bg-zinc-50 dark:hover:bg-zinc-800/60' => $item->id !== $turn->id,
                            ])
                            @if ($item->id === $turn->id) aria-current="page" @endif>
                            <div class="flex items-center justify-between gap-2 text-xs text-zinc-500">
                                <span class="flex min-w-0 items-center gap-1">
                                    <span @class(['size-1.5 shrink-0 rounded-full', 'bg-red-500' => $item->status === \App\Enums\MessageStatus::Failed, 'bg-zinc-300 dark:bg-zinc-600' => $item->status !== \App\Enums\MessageStatus::Failed])></span>
                                    {{ $item->kindLabel() }} · <x-datetime :value="$item->createdAt" />
                                </span>
                                @if ($this->projectCost !== null)
                                    <x-usd :value="$item->cost" class="shrink-0" />
                                @endif
                            </div>
                            <div class="line-clamp-2 wrap-anywhere text-zinc-700 dark:text-zinc-200">{{ \Illuminate\Support\Str::limit((string) $item->request, 140) }}</div>
                        </a>
                    </li>
                @endforeach
            </ol>
        </aside>
    </div>
</div>
