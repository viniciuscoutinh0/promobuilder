@php
    $turn = $this->turn;
    $kind = \App\Enums\TurnKind::fromRequest(\App\Enums\MessageKind::tryFrom((string) $turn->request_kind));
    $entries = $turn->activity ?? [];
    $stepNumber = 0;
    $seconds = $turn->status->isFinal() ? $turn->created_at->diffInSeconds($turn->updated_at) : null;
@endphp

<div class="mx-auto max-w-7xl space-y-6 p-6">
    <div class="space-y-2">
        <flux:breadcrumbs>
            <flux:breadcrumbs.item :href="route('admin.chats.index')" wire:navigate>Análise dos chats</flux:breadcrumbs.item>
            <flux:breadcrumbs.item>Turno #{{ $turn->id }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>
        <div class="flex flex-wrap items-center gap-2">
            <flux:heading size="xl" class="min-w-0 wrap-anywhere">{{ $turn->project_name }}</flux:heading>
            <flux:badge size="sm" :color="$kind->color()">{{ $kind->label() }}{{ $kind === \App\Enums\TurnKind::Fix && $turn->request_autofix_attempt ? ' '.$turn->request_autofix_attempt : '' }}</flux:badge>
            <flux:badge size="sm" :color="match ($turn->status) { \App\Enums\MessageStatus::Completed => 'green', \App\Enums\MessageStatus::Failed => 'red', default => 'zinc' }">{{ $turn->status->label() }}</flux:badge>
        </div>
        <flux:text>
            {{ $turn->user_name ?? 'Plataforma' }} · <x-datetime :value="$turn->created_at" />
            · <flux:link :href="route('projects.show', $turn->project_slug)" wire:navigate>Abrir o projeto</flux:link>
        </flux:text>
    </div>

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-6">
            <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                <flux:card size="sm" class="space-y-1">
                    <flux:text>Custo</flux:text>
                    <flux:heading size="xl"><x-usd :value="$turn->cost_usd" /></flux:heading>
                </flux:card>
                <flux:card size="sm" class="space-y-1">
                    <flux:text>Modelo</flux:text>
                    <div class="truncate font-mono text-sm" title="{{ $turn->model }}">{{ $turn->model ?? '—' }}</div>
                    <flux:text size="sm">{{ $turn->provider_name ?? '—' }}</flux:text>
                </flux:card>
                <flux:card size="sm" class="space-y-1">
                    <flux:text>Passos e ferramentas</flux:text>
                    <flux:heading size="xl" class="tabular-nums">{{ $turn->steps ?? '—' }} <span class="text-base font-normal text-zinc-500">/ {{ $turn->tool_calls ?? '—' }}</span></flux:heading>
                </flux:card>
                <flux:card size="sm" class="space-y-1">
                    <flux:text>Duração</flux:text>
                    <flux:heading size="xl" class="tabular-nums">{{ $seconds === null ? '—' : \Carbon\CarbonInterval::seconds((int) $seconds)->cascade()->forHumans(short: true) }}</flux:heading>
                </flux:card>
            </div>

            <flux:card size="sm">
                <dl class="grid grid-cols-2 gap-x-6 gap-y-1 text-sm sm:grid-cols-5">
                    <div><dt class="text-zinc-500">Input</dt><dd><x-tokens :n="$turn->input_tokens" /></dd></div>
                    <div><dt class="text-zinc-500">Cache lido</dt><dd><x-tokens :n="$turn->cached_input_tokens ?? 0" /></dd></div>
                    <div><dt class="text-zinc-500">Cache escrito</dt><dd><x-tokens :n="$turn->cache_write_tokens ?? 0" /></dd></div>
                    <div><dt class="text-zinc-500">Output</dt><dd><x-tokens :n="$turn->output_tokens" /></dd></div>
                    <div><dt class="text-zinc-500">Raciocínio</dt><dd>@if ($turn->reasoning_tokens === null) <span class="text-zinc-400">—</span> @else <x-tokens :n="$turn->reasoning_tokens" /> @endif</dd></div>
                </dl>
            </flux:card>

            <section class="space-y-2">
                <flux:heading>Pedido</flux:heading>
                <flux:card size="sm" class="space-y-3">
                    <div class="text-sm whitespace-pre-line wrap-anywhere">{{ $turn->request_content ?? 'Sem pedido antes desta resposta.' }}</div>
                    @if ($this->attachments->isNotEmpty() || $turn->skillsUsed->isNotEmpty())
                        <div class="flex flex-wrap gap-1">
                            @foreach ($turn->skillsUsed as $skill)
                                <flux:badge size="sm" color="accent" icon="sparkles" icon:variant="micro" wire:key="skill-{{ $skill->id }}">{{ $skill->title }}</flux:badge>
                            @endforeach
                            @foreach ($this->attachments as $file)
                                <flux:badge size="sm" icon="paper-clip" icon:variant="micro" wire:key="file-{{ $file->id }}">{{ $file->name }}</flux:badge>
                            @endforeach
                        </div>
                    @endif
                </flux:card>
            </section>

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
                    <flux:text>Sem atividade registrada: a resposta não chamou nenhuma ferramenta, ou é anterior a este registro.</flux:text>
                @else
                    <ol class="space-y-3 border-s border-zinc-200 ps-4 dark:border-zinc-700">
                        @foreach ($entries as $index => $entry)
                            <li wire:key="entry-{{ $index }}" class="relative">
                                @switch($entry['type'])
                                    @case(\App\Enums\ActivityEntryType::Thought->value)
                                        <div class="flex gap-2 text-zinc-500 dark:text-zinc-400">
                                            <flux:icon.light-bulb variant="mini" class="mt-0.5 size-4 shrink-0" />
                                            <x-chat.markdown :text="$entry['text']" class="min-w-0 text-zinc-500! italic dark:text-zinc-400!" />
                                        </div>
                                        @break
                                    @case(\App\Enums\ActivityEntryType::Text->value)
                                        <x-chat.markdown :text="$entry['text']" />
                                        @break
                                    @case(\App\Enums\ActivityEntryType::Tool->value)
                                        <div x-data="{ open: false }" class="text-sm">
                                            <button type="button" class="flex w-full min-w-0 items-start gap-2 text-start" x-on:click="open = ! open" x-bind:aria-expanded="open ? 'true' : 'false'" @disabled(! isset($entry['arguments']))>
                                                <flux:icon.wrench variant="mini" @class(['mt-0.5 size-4 shrink-0', 'text-red-500 dark:text-red-400' => $entry['ok'] === false, 'text-zinc-400' => $entry['ok'] !== false]) />
                                                <span class="min-w-0 flex-1 wrap-anywhere">{{ $entry['label'] }} <code class="text-xs text-zinc-500">{{ $entry['name'] }}</code></span>
                                                @if ($entry['ok'] === false)
                                                    <flux:badge size="sm" color="red" class="shrink-0">falhou</flux:badge>
                                                @elseif ($entry['ok'] === null)
                                                    <flux:badge size="sm" class="shrink-0">sem resultado</flux:badge>
                                                @endif
                                                @isset($entry['arguments'])
                                                    <flux:icon.chevron-down variant="micro" class="mt-0.5 size-4 shrink-0 text-zinc-400" x-bind:class="open && 'rotate-180'" />
                                                @endisset
                                            </button>
                                            @isset($entry['arguments'])
                                                <pre x-show="open" x-cloak class="mt-2 max-h-72 overflow-auto overscroll-contain rounded-lg bg-zinc-100 p-3 font-mono text-xs whitespace-pre-wrap wrap-anywhere dark:bg-zinc-800">{{ $entry['arguments'] }}</pre>
                                            @endisset
                                        </div>
                                        @break
                                    @case(\App\Enums\ActivityEntryType::Step->value)
                                        @php($stepNumber++)
                                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md bg-zinc-50 px-2 py-1 text-xs text-zinc-500 dark:bg-zinc-800/60 dark:text-zinc-400">
                                            <span class="font-medium text-zinc-700 dark:text-zinc-200">Chamada {{ $stepNumber }} ao modelo</span>
                                            <span>input <x-tokens :n="$entry['input']" /></span>
                                            @if ($entry['cache_read'])
                                                <span>cache lido <x-tokens :n="$entry['cache_read']" /></span>
                                            @endif
                                            @if ($entry['cache_write'])
                                                <span>cache escrito <x-tokens :n="$entry['cache_write']" /></span>
                                            @endif
                                            <span>output <x-tokens :n="$entry['output']" /></span>
                                            @if ($entry['reasoning'])
                                                <span>raciocínio <x-tokens :n="$entry['reasoning']" /></span>
                                            @endif
                                        </div>
                                        @break
                                @endswitch
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>

            <section class="space-y-2">
                <flux:heading>Resposta</flux:heading>
                @if ($turn->error)
                    <flux:callout variant="danger" icon="exclamation-triangle" heading="Erro">
                        <flux:callout.text><span class="font-mono text-xs wrap-anywhere">{{ $turn->error }}</span></flux:callout.text>
                    </flux:callout>
                @endif
                <flux:card size="sm">
                    @if (filled($turn->content))
                        <x-chat.markdown :text="$turn->content" />
                    @else
                        <flux:text>Sem texto.</flux:text>
                    @endif
                </flux:card>
            </section>
        </div>

        <aside class="min-w-0 space-y-2 lg:sticky lg:top-6 lg:self-start">
            <div class="flex items-baseline justify-between gap-2">
                <flux:heading>Histórico do chat</flux:heading>
                <flux:text size="sm"><x-count :n="$this->history->count()" one="turno" many="turnos" /></flux:text>
            </div>
            @php($priced = $this->history->whereNotNull('cost_usd'))
            <flux:text size="sm">Total do projeto: <x-usd :value="$priced->isEmpty() ? null : $priced->sum(fn ($t) => (float) $t->cost_usd)" class="font-medium text-zinc-800 dark:text-white" /></flux:text>
            <ol class="max-h-[70dvh] space-y-1 overflow-y-auto overscroll-contain pe-1">
                @foreach ($this->history as $item)
                    @php($itemKind = \App\Enums\TurnKind::fromRequest(\App\Enums\MessageKind::tryFrom((string) $item->request_kind)))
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
                                    {{ $itemKind->label() }} · <x-datetime :value="$item->created_at" />
                                </span>
                                <x-usd :value="$item->cost_usd" class="shrink-0" />
                            </div>
                            <div class="line-clamp-2 wrap-anywhere text-zinc-700 dark:text-zinc-200">{{ \Illuminate\Support\Str::limit((string) $item->request_content, 140) }}</div>
                        </a>
                    </li>
                @endforeach
            </ol>
        </aside>
    </div>
</div>
