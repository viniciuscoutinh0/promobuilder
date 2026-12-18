@php
    $totals = $this->totals;
    $openProject = $this->filters['project'] === '' ? null : (int) $this->filters['project'];
    $heading = implode(' · ', array_filter([$this->projectName, ...$activeFilters]));
    $projectRows = [
        ['id' => null, 'name' => 'Todos os projetos', 'turns' => $this->chatProjects->sum('turns'), 'failed' => $this->chatProjects->sum('failed'), 'cost' => $this->chatProjects->whereNotNull('cost')->isEmpty() ? null : $this->chatProjects->sum('cost'), 'lastTurnAt' => null],
        ...$this->chatProjects->map(fn ($project) => (array) $project + ['id' => $project->projectId]),
    ];
@endphp

<x-admin.page title="Análise dos chats" subtitle="Cada pedido e a resposta do agente: o que ele fez, quantos tokens gastou e quanto custou, pelo preço atual de cada modelo.">
    <x-slot:actions>
        <div class="w-44">
            <flux:select variant="listbox" wire:model.live="filters.days" aria-label="Período">
                @foreach ($periods as $days => $label)
                    <flux:select.option :value="(string) $days">{{ $label }}</flux:select.option>
                @endforeach
                <flux:select.option value="">Todo o período</flux:select.option>
            </flux:select>
        </div>
        <div class="w-40">
            <flux:select variant="listbox" wire:model.live="filters.sort" aria-label="Ordem">
                @foreach ($sorts as $sort)
                    <flux:select.option :value="$sort->value">{{ $sort->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </x-slot:actions>

    <div class="space-y-6" wire:loading.delay.class="opacity-50" wire:loading.attr="aria-busy">
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
        <flux:card size="sm" body="inset" variant="soft" class="flex flex-col">
            <flux:card.header><flux:card.heading class="truncate" title="Custo">Custo</flux:card.heading></flux:card.header>
            <flux:card.body class="flex-1 space-y-1">
                <flux:heading size="xl"><x-usd :value="$totals->knownCost()" empty="Sem preço" /></flux:heading>
                <flux:text size="sm"><x-count :n="$totals->nakanos" one="nakano" many="nakanos" /></flux:text>
            </flux:card.body>
        </flux:card>
        <flux:card size="sm" body="inset" variant="soft" class="flex flex-col">
            <flux:card.header><flux:card.heading class="truncate" title="Respostas">Respostas</flux:card.heading></flux:card.header>
            <flux:card.body class="flex-1 space-y-1">
                <flux:heading size="xl"><x-tokens :n="$totals->answers" /></flux:heading>
            </flux:card.body>
        </flux:card>
        <flux:card size="sm" body="inset" variant="soft" class="flex flex-col">
            <flux:card.header><flux:card.heading class="truncate" title="Custo médio por resposta">Custo médio</flux:card.heading></flux:card.header>
            <flux:card.body class="flex-1 space-y-1">
                <flux:heading size="xl"><x-usd :value="$totals->averageCost()" empty="Sem preço" /></flux:heading>
            </flux:card.body>
        </flux:card>
        <flux:card size="sm" body="inset" variant="soft" class="flex flex-col">
            <flux:card.header><flux:card.heading class="truncate" title="Taxa de erro">Taxa de erro</flux:card.heading></flux:card.header>
            <flux:card.body class="flex-1 space-y-1">
                <flux:heading size="xl" class="tabular-nums">
                    {{ $totals->errorRate() === null ? '—' : \Illuminate\Support\Number::percentage($totals->errorRate() * 100, maxPrecision: 1, locale: app()->getLocale()) }}
                </flux:heading>
            </flux:card.body>
        </flux:card>
        <flux:card size="sm" body="inset" variant="soft" class="col-span-2 flex flex-col lg:col-span-1">
            <flux:card.header><flux:card.heading>Tokens</flux:card.heading></flux:card.header>
            <flux:card.body class="flex-1">
                <dl class="grid grid-cols-[auto_1fr] gap-x-3 text-sm">
                    <dt class="text-zinc-500">Input</dt><dd class="text-end"><x-tokens :n="$totals->inputTokens" /></dd>
                    <dt class="text-zinc-500">Cache lido</dt><dd class="text-end"><x-tokens :n="$totals->cacheReadTokens" /></dd>
                    @if ($totals->cacheWriteTokens > 0)
                        <dt class="text-zinc-500">Cache escrito</dt><dd class="text-end"><x-tokens :n="$totals->cacheWriteTokens" /></dd>
                    @endif
                    <dt class="text-zinc-500">Output</dt><dd class="text-end"><x-tokens :n="$totals->outputTokens" /></dd>
                    @if ($totals->reasoningTokens > 0)
                        <dt class="text-zinc-500">Raciocínio</dt><dd class="text-end"><x-tokens :n="$totals->reasoningTokens" /></dd>
                    @endif
                </dl>
            </flux:card.body>
        </flux:card>
    </div>

    @if ($totals->unpriced > 0)
        <flux:callout variant="warning" icon="currency-dollar">
            <flux:callout.heading><x-count :n="$totals->unpriced" one="resposta sem preço" many="respostas sem preço" />: o custo acima não as inclui.</flux:callout.heading>
            <flux:callout.text>
                @foreach ($totals->unpricedModels as $model)
                    <span class="font-mono text-xs">{{ $model['provider'] ? $model['provider'].' · ' : '' }}{{ $model['model'] }}</span> (<x-count :n="$model['answers']" one="resposta" many="respostas" />)@if (! $loop->last), @endif
                @endforeach
            </flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" :href="route('admin.models')" wire:navigate>Cadastrar preços</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    <div class="grid items-start gap-6 lg:grid-cols-[18rem_minmax(0,1fr)]">
    <flux:card body="inset" variant="soft" class="lg:sticky lg:top-4">
        <flux:card.header>
            <flux:card.heading>Projetos</flux:card.heading>
            <flux:card.subheading><x-count :n="$this->chatProjects->count()" one="projeto com chat" many="projetos com chat" /></flux:card.subheading>
        </flux:card.header>
        <flux:card.body>
            <nav aria-label="Projetos" class="max-h-96 overflow-y-auto p-2 lg:max-h-[calc(100dvh-10rem)]">
                <ul class="space-y-0.5">
                    @foreach ($projectRows as $row)
                        <li wire:key="chat-project-{{ $row['id'] ?? 'all' }}">
                            <button type="button" wire:click="selectProject({{ $row['id'] ?? 'null' }})" @if ($row['id'] === $openProject) aria-current="true" @endif
                                @class([
                                    'w-full rounded-lg px-3 py-2 text-start transition-colors hover:bg-zinc-100 dark:hover:bg-zinc-700/50',
                                    'bg-zinc-100 dark:bg-zinc-700' => $row['id'] === $openProject,
                                ])>
                                <span class="flex items-baseline justify-between gap-3">
                                    <span class="min-w-0 truncate text-sm font-medium text-zinc-800 dark:text-white" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                                    <span class="shrink-0 text-sm tabular-nums text-zinc-800 dark:text-white"><x-usd :value="$row['cost']" /></span>
                                </span>
                                <span class="mt-0.5 flex items-baseline justify-between gap-3 text-xs text-zinc-500">
                                    <span class="tabular-nums">
                                        <x-count :n="$row['turns']" one="turno" many="turnos" />@if ($row['failed'] > 0) · <span class="text-red-600 dark:text-red-400"><x-count :n="$row['failed']" one="com erro" many="com erro" /></span>@endif
                                    </span>
                                    @if ($row['lastTurnAt'])
                                        <span class="shrink-0" title="{{ $row['lastTurnAt']->format('d/m/Y H:i') }}">{{ $row['lastTurnAt']->diffForHumans(short: true) }}</span>
                                    @endif
                                </span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            </nav>
        </flux:card.body>
    </flux:card>

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading class="truncate" :title="$heading === '' ? null : $heading">{{ $heading === '' ? 'Todos os turnos' : $heading }}</flux:card.heading>
            <flux:card.subheading><x-count :n="$this->turns->total()" one="turno" many="turnos" /></flux:card.subheading>
            <flux:card.actions>
                @if ($activeFilters !== [])
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="clearFilters">Limpar filtros</flux:button>
                @endif
                <flux:dropdown position="bottom" align="end">
                    <flux:button size="sm" icon="funnel" data-active-filters="{{ count($activeFilters) }}">
                        Filtros
                        @if ($activeFilters !== [])
                            <flux:badge size="sm" color="accent" class="ms-1 tabular-nums">{{ count($activeFilters) }}</flux:badge>
                        @endif
                    </flux:button>
                    <flux:popover class="grid w-[34rem] max-w-[calc(100vw-2rem)] grid-cols-1 gap-3 sm:grid-cols-2">
                        <flux:select variant="listbox" searchable wire:model.live="filters.user" label="Usuário">
                            <flux:select.option value="">Todos os usuários</flux:select.option>
                            @foreach ($this->users as $user)
                                <flux:select.option :value="(string) $user->id" wire:key="user-{{ $user->id }}"><x-slot:icon><flux:avatar size="xs" circle :name="$user->name" :initials="$user->initials" class="me-2" /></x-slot:icon>{{ $user->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:select variant="listbox" wire:model.live="filters.model" label="Modelo">
                            <flux:select.option value="">Todos os modelos</flux:select.option>
                            @foreach ($this->models as $model)
                                <flux:select.option :value="$model" wire:key="model-{{ $model }}">{{ $model }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        @if ($this->skills->isNotEmpty())
                            <flux:select variant="listbox" searchable wire:model.live="filters.skill" label="Habilidade">
                                <flux:select.option value="">Todas as habilidades</flux:select.option>
                                @foreach ($this->skills as $skill)
                                    <flux:select.option :value="(string) $skill->id" wire:key="skill-{{ $skill->id }}">{{ $skill->title }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        @endif
                        <flux:select variant="listbox" wire:model.live="filters.kind" label="Tipo">
                            <flux:select.option value="">Todos os tipos</flux:select.option>
                            @foreach ($kinds as $kind)
                                <flux:select.option :value="$kind->value">{{ $kind->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <div class="sm:col-span-2"><flux:checkbox wire:model.live="filters.problems" :label="\App\Livewire\Admin\Chats\Index::ONLY_PROBLEMS" /></div>
                    </flux:popover>
                </flux:dropdown>
            </flux:card.actions>
        </flux:card.header>
        <flux:card.body>
            <flux:table bleed :paginate="$this->turns">
                <flux:table.columns>
                    <flux:table.column>Quando</flux:table.column>
                    <flux:table.column>Pedido</flux:table.column>
                    <flux:table.column>Modelo</flux:table.column>
                    <flux:table.column align="end">Passos</flux:table.column>
                    <flux:table.column align="end">Tokens</flux:table.column>
                    <flux:table.column align="end">Custo</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->turns as $turn)
                        <flux:table.row :key="$turn->id">
                            <flux:table.cell class="align-top">
                                <div class="whitespace-nowrap tabular-nums"><x-datetime :value="$turn->createdAt" /></div>
                                <div class="max-w-40 truncate text-xs text-zinc-500" title="{{ $turn->userName }}">{{ $turn->userName ?? '—' }}</div>
                            </flux:table.cell>
                            <flux:table.cell class="max-w-md align-top whitespace-normal">
                                <div class="flex min-w-0 items-center gap-1.5">
                                    <flux:badge size="sm" :color="$turn->kind->color()" class="shrink-0">{{ $turn->kindLabel() }}</flux:badge>
                                    @if ($turn->status !== \App\Enums\MessageStatus::Completed)
                                        <flux:badge size="sm" :color="$turn->status->color()" class="shrink-0">{{ $turn->status->label() }}</flux:badge>
                                    @endif
                                    @if ($openProject === null)
                                        <span class="min-w-0 truncate text-xs text-zinc-500" title="{{ $turn->projectName }}">{{ $turn->projectName }}</span>
                                    @endif
                                </div>
                                <a href="{{ route('admin.chats.show', $turn->id) }}" wire:navigate class="mt-1 line-clamp-2 wrap-anywhere text-zinc-800 hover:underline dark:text-white">{{ filled($turn->request) ? \Illuminate\Support\Str::limit((string) $turn->request, 200) : 'Ver o turno' }}</a>
                            </flux:table.cell>
                            <flux:table.cell class="align-top">
                                <div class="font-mono text-xs">{{ $turn->model ?? '—' }}</div>
                                @if ($turn->providerName)
                                    <div class="text-xs text-zinc-500">{{ $turn->providerName }}</div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end" class="align-top tabular-nums">
                                {{ $turn->steps ?? '—' }}
                                @if ($turn->toolCalls)
                                    <div class="text-xs text-zinc-500"><x-count :n="$turn->toolCalls" one="ferramenta" many="ferramentas" /></div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end" class="align-top">
                                <x-tokens :n="$turn->inputTokens + $turn->outputTokens" />
                                @if ($turn->cacheReadTokens)
                                    <div class="text-xs text-zinc-500"><x-tokens :n="$turn->cacheReadTokens" /> em cache</div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end" class="align-top font-medium">
                                <x-usd :value="$turn->cost" />
                                @if ($turn->nakanos !== null)
                                    <div class="text-xs font-normal text-zinc-500"><x-count :n="$turn->nakanos" one="nakano" many="nakanos" /></div>
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <x-table-empty colspan="6" icon="chat-bubble-left-right">Nenhum turno com esses filtros.</x-table-empty>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card.body>
    </flux:card>
    </div>
    </div>
</x-admin.page>
