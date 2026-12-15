<div class="h-full overflow-y-auto p-4">
    <div class="mx-auto max-w-3xl space-y-6">
        <div class="space-y-1">
            <flux:heading size="lg" level="2">Rotinas</flux:heading>
            <flux:text>Tarefas que o app faz sozinho, no horário: ler dados, avisar por e-mail e gravar nas tabelas do app. Peça ao agente a rotina que você quer; ela fica na pasta <code>routines/</code>.</flux:text>
        </div>

        @if ($this->routines === [])
            <x-empty-state icon="clock" heading="Nenhuma rotina ainda"
                text="Peça ao agente, por exemplo: “toda segunda às 8h, mande para compras os produtos com estoque abaixo de 10”." />
        @else
            <div class="space-y-3">
                @foreach ($this->routines as $name => $routine)
                    @php($on = $this->enabled->get($name))
                    @php($isPublished = isset($this->published[$name]))
                    <flux:card size="sm" variant="soft" wire:key="routine-{{ $name }}" class="space-y-3">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <flux:heading class="font-mono text-sm">{{ $name }}</flux:heading>
                                    @if ($on && $on->next_run_at)
                                        <flux:badge size="sm" color="green">Ligada</flux:badge>
                                    @elseif ($on)
                                        <flux:badge size="sm" color="amber">Pausada</flux:badge>
                                    @elseif (! $isPublished)
                                        <flux:badge size="sm" color="zinc">Publique para ligar</flux:badge>
                                    @else
                                        <flux:badge size="sm" color="zinc">Desligada</flux:badge>
                                    @endif
                                </div>
                                @if ($routine->description !== '')
                                    <flux:text>{{ $routine->description }}</flux:text>
                                @endif
                                <flux:text size="sm">
                                    {{ ($this->published[$name] ?? $routine)->schedule->summary() }}
                                    @if ($on?->next_run_at)
                                        · próxima em {{ $on->next_run_at->setTimezone(App\Data\Schedules\ScheduleData::TIMEZONE)->format('d/m H:i') }}
                                    @elseif ($on)
                                        · a versão publicada não tem esta rotina
                                    @endif
                                </flux:text>
                            </div>
                            <div class="flex shrink-0 gap-2">
                                @if ($this->canRun)
                                    <flux:button size="sm" icon="play" icon:variant="micro" wire:click="runNow('{{ $name }}')" wire:loading.attr="disabled" wire:target="runNow('{{ $name }}')">Executar no preview</flux:button>
                                @endif
                                @if ($this->canManage)
                                    @if ($on)
                                        <flux:button size="sm" wire:click="disable('{{ $name }}')">Desligar</flux:button>
                                    @elseif ($isPublished)
                                        <flux:button size="sm" variant="primary" wire:click="enable('{{ $name }}')"
                                            wire:confirm="Ligar a rotina? Ela roda no app publicado com o seu acesso aos dados, e você recebe um aviso se falhar.">Ligar</flux:button>
                                    @endif
                                @endif
                            </div>
                        </div>
                    </flux:card>
                @endforeach
            </div>

            @unless ($this->canManage)
                <flux:text size="sm">{{ App\Livewire\Projects\Routines::ONLY_OWNER }}</flux:text>
            @endunless
        @endif

        <flux:card body="inset" variant="soft">
            <flux:card.header>
                <flux:card.heading>Execuções</flux:card.heading>
                <flux:card.subheading>As últimas, agendadas no app publicado ou feitas no preview.</flux:card.subheading>
            </flux:card.header>
            <flux:card.body>
                <flux:table bleed>
                    <flux:table.columns>
                        <flux:table.column>Quando</flux:table.column>
                        <flux:table.column>Rotina</flux:table.column>
                        <flux:table.column>Onde</flux:table.column>
                        <flux:table.column>Resultado</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse ($this->runs as $run)
                            <flux:table.row :key="$run->id">
                                <flux:table.cell class="tabular-nums">{{ $run->created_at->setTimezone(App\Data\Schedules\ScheduleData::TIMEZONE)->format('d/m H:i') }}</flux:table.cell>
                                <flux:table.cell class="font-mono text-xs">{{ $run->name }}</flux:table.cell>
                                <flux:table.cell>{{ $run->environment->label() }} · {{ $run->trigger->label() }}@if ($run->user) · {{ $run->user->name }}@endif</flux:table.cell>
                                <flux:table.cell>
                                    <div class="flex items-center gap-2">
                                        <flux:badge size="sm" :color="$run->status->color()">{{ $run->status->label() }}</flux:badge>
                                        <span class="text-xs text-zinc-500 tabular-nums"><x-count :n="$run->rows" one="linha" many="linhas" /></span>
                                    </div>
                                    @if ($run->error)
                                        <flux:text size="sm" class="mt-1 max-w-md break-words font-mono text-xs">{{ $run->error }}</flux:text>
                                    @endif
                                </flux:table.cell>
                            </flux:table.row>
                        @empty
                            <x-table-empty colspan="4">Nenhuma execução ainda.</x-table-empty>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            </flux:card.body>
        </flux:card>
    </div>
</div>
