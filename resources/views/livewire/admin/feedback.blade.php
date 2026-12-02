<div class="mx-auto max-w-6xl space-y-6 p-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">Feedback da IA</flux:heading>
            <flux:text>Respostas que receberam 👎. Problemas recorrentes viram regras do agente.</flux:text>
        </div>
        <div class="flex gap-2">
            <div class="w-48">
                <flux:select variant="listbox" wire:model.live="filters.reason">
                    <flux:select.option value="">Todos os motivos</flux:select.option>
                    @foreach ($reasons as $reason)
                        <flux:select.option :value="$reason->value">{{ $reason->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <div class="w-44">
                <flux:select variant="listbox" wire:model.live="filters.days">
                    @foreach ($periods as $days => $label)
                        <flux:select.option :value="$days">{{ $label }}</flux:select.option>
                    @endforeach
                    <flux:select.option value="">Todo o período</flux:select.option>
                </flux:select>
            </div>
        </div>
    </div>

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading>{{ $reasonLabel }}</flux:card.heading>
            <flux:card.subheading>{{ $this->downvotes->total() }} {{ $this->downvotes->total() === 1 ? 'resposta' : 'respostas' }} · {{ $periodLabel }}</flux:card.subheading>
        </flux:card.header>
        <flux:card.body>
            <flux:table bleed :paginate="$this->downvotes">
                <flux:table.columns>
                    <flux:table.column>Projeto</flux:table.column>
                    <flux:table.column>Motivo</flux:table.column>
                    <flux:table.column>Comentário</flux:table.column>
                    <flux:table.column>Resposta da IA</flux:table.column>
                    <flux:table.column>Quem</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->downvotes as $vote)
                        <flux:table.row :key="$vote->id">
                            <flux:table.cell>
                                <flux:link :href="route('projects.show', $vote->message->project)" wire:navigate class="font-medium">{{ $vote->message->project->name }}</flux:link>
                                @if ($vote->message->version)
                                    <div class="text-xs text-zinc-500">versão {{ $vote->message->version->number }}</div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>{{ $vote->reason?->label() ?? '—' }}</flux:table.cell>
                            <flux:table.cell class="max-w-xs whitespace-normal">{{ $vote->comment ?? '—' }}</flux:table.cell>
                            <flux:table.cell class="max-w-xs whitespace-normal text-zinc-500">{{ Str::limit($vote->message->content, 160) }}</flux:table.cell>
                            <flux:table.cell>
                                <div>{{ $vote->user->name }}</div>
                                <div class="text-xs text-zinc-500">{{ $vote->created_at->format('d/m/Y H:i') }}</div>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="5" class="text-center text-zinc-500">Nenhum 👎 no período.</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card.body>
    </flux:card>
</div>
