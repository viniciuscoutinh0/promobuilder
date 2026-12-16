<x-admin.page title="Níveis em IA" subtitle="O resultado mais recente da avaliação de IA de cada pessoa.">
    <x-slot:actions>
        <div class="w-48">
            <flux:select variant="listbox" wire:model.live="filters.level">
                <flux:select.option value="">Todos os níveis</flux:select.option>
                @foreach ($levels as $level)
                    <flux:select.option :value="$level->value">{{ $level->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </x-slot:actions>

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading><x-count :n="$this->assessments->total()" one="pessoa" many="pessoas" /></flux:card.heading>
        </flux:card.header>
        <flux:card.body>
            <flux:table bleed :paginate="$this->assessments">
                <flux:table.columns>
                    <flux:table.column>Pessoa</flux:table.column>
                    <flux:table.column>Departamento</flux:table.column>
                    <flux:table.column>Nível</flux:table.column>
                    <flux:table.column>Interesse</flux:table.column>
                    <flux:table.column>Data</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->assessments as $assessment)
                        <flux:table.row :key="$assessment->id">
                            <flux:table.cell>
                                <div class="font-medium">{{ $assessment->user->name }}</div>
                                <div class="text-xs text-zinc-500">{{ $assessment->user->email }}</div>
                            </flux:table.cell>
                            <flux:table.cell>
                                <div>{{ $assessment->user->department ?? '—' }}</div>
                                @if ($assessment->user->job_title)
                                    <div class="text-xs text-zinc-500">{{ $assessment->user->job_title }}</div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>
                                @if ($assessment->level)
                                    <flux:badge size="sm" :color="$assessment->level->color()">{{ $assessment->level->label() }}</flux:badge>
                                @else
                                    <span class="text-zinc-500">Sem resultado</span>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell class="max-w-xs whitespace-normal">{{ $assessment->interest ?? '—' }}</flux:table.cell>
                            <flux:table.cell><x-datetime :value="$assessment->finished_at" /></flux:table.cell>
                        </flux:table.row>
                    @empty
                        <x-table-empty colspan="5" icon="academic-cap">Ninguém concluiu a avaliação ainda.</x-table-empty>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card.body>
    </flux:card>
</x-admin.page>
