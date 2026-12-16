<div class="h-full overflow-y-auto p-4">
    <div class="mx-auto max-w-3xl space-y-6">
        <div class="space-y-1">
            <flux:heading size="lg" level="2">Rotinas</flux:heading>
            <flux:text>Tarefas que o app faz sozinho, no horário: ler dados, avisar por e-mail e gravar nas tabelas do app. Peça ao agente a rotina que você quer; ela fica na pasta <code>routines/</code>.</flux:text>
        </div>

        <flux:card body="inset" variant="soft" aria-labelledby="routines-list">
            <flux:card.header>
                <flux:card.heading id="routines-list">Rotinas da última versão <span class="font-normal text-zinc-500">· {{ count($this->routines) }}</span></flux:card.heading>
                <flux:card.subheading>{{ $this->canManage ? 'Ligue as que a versão publicada tem. Elas rodam no app publicado com o seu acesso aos dados.' : App\Livewire\Projects\Routines::ONLY_OWNER }}</flux:card.subheading>
            </flux:card.header>
            <flux:card.body class="p-0">
                <x-tile.grid>
                    @forelse ($this->routines as $name => $routine)
                        {{-- @php() one-liners: Blade breaks when a file mixes @php() with an @php block. --}}
                        @php($on = $this->enabled->get($name))
                        @php($isPublished = isset($this->published[$name]))
                        @php($when = ($this->published[$name] ?? $routine)->schedule->summary().($on?->next_run_at ? ' · próxima em '.$on->next_run_at->setTimezone(App\Data\Schedules\ScheduleData::TIMEZONE)->format('d/m H:i') : ($on ? ' · a versão publicada não tem esta rotina' : '')))
                        <x-tile wire:key="routine-{{ $name }}" icon="clock" :heading="$name" mono :text="$when" :hint="$routine->description !== '' ? $routine->description.' · '.$when : $when">
                            <x-slot:badges>
                                @if ($on && $on->next_run_at)
                                    <flux:badge size="sm" color="green">Ligada</flux:badge>
                                @elseif ($on)
                                    <flux:badge size="sm" color="amber">Pausada</flux:badge>
                                @elseif (! $isPublished)
                                    <flux:badge size="sm" color="zinc">Publique para ligar</flux:badge>
                                @endif
                            </x-slot:badges>
                            @if ($this->canRun)
                                <flux:button size="sm" variant="ghost" icon="play" tooltip="Executar no preview" aria-label="Executar {{ $name }} no preview"
                                    wire:click="runNow('{{ $name }}')" :disabled="$waitingForRun" />
                            @endif
                            @if ($this->canManage)
                                @if ($on)
                                    <flux:button size="sm" wire:click="disable('{{ $name }}')">Desligar</flux:button>
                                @elseif ($isPublished)
                                    <flux:button size="sm" variant="primary" wire:click="enable('{{ $name }}')"
                                        wire:confirm="Ligar a rotina? Ela roda no app publicado com o seu acesso aos dados, e você recebe um aviso se falhar.">Ligar</flux:button>
                                @endif
                            @endif
                        </x-tile>
                    @empty
                        <x-empty-state class="@xl:col-span-2" icon="clock" heading="Nenhuma rotina ainda"
                            text="Peça ao agente, por exemplo: “toda segunda às 8h, mande para compras os produtos com estoque abaixo de 10”." />
                    @endforelse
                </x-tile.grid>
            </flux:card.body>
        </flux:card>

        {{-- Polls only while a preview run this person queued has not ended. --}}
        <div @if ($waitingForRun) wire:poll.3s="checkRun" @endif>
        <flux:card body="inset" variant="soft">
            <flux:card.header>
                @if ($waitingForRun)
                    <flux:card.actions><flux:badge size="sm" color="zinc" icon="arrow-path">Executando no preview…</flux:badge></flux:card.actions>
                @endif
                <flux:card.heading>Execuções <span class="font-normal text-zinc-500">· {{ $this->runs->count() }}</span></flux:card.heading>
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
                            <x-table-empty colspan="4" icon="clock">Nenhuma execução ainda.</x-table-empty>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            </flux:card.body>
        </flux:card>
        </div>
    </div>
</div>
