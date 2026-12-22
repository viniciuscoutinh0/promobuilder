<x-admin.page title="Feedback da IA" subtitle="Respostas que receberam 👎. Problemas recorrentes viram regras do agente.">
    <x-slot:actions>
            <div class="w-48">
                <flux:select variant="listbox" wire:model.live="filters.reason">
                    <flux:select.option value="">{{ $allReasons }}</flux:select.option>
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
                    <flux:select.option value="">{{ $allTime }}</flux:select.option>
                </flux:select>
            </div>
            @if ($this->skills->isNotEmpty())
                <div class="w-48">
                    <flux:select variant="listbox" searchable wire:model.live="filters.skill">
                        <flux:select.option value="">Todas as habilidades</flux:select.option>
                        @foreach ($this->skills as $skill)
                            <flux:select.option :value="(string) $skill->id">{{ $skill->title }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            @endif
    </x-slot:actions>

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading>{{ $reasonLabel }}</flux:card.heading>
            <flux:card.subheading><x-count :n="$this->downvotes->total()" one="resposta" many="respostas" /> · {{ $periodLabel }}{{ $skillLabel ? ' · habilidade '.$skillLabel : '' }}</flux:card.subheading>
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
                                @if ($vote->message->project->trashed())
                                    <div class="font-medium">{{ $vote->message->project->name }}</div>
                                    <div class="text-xs text-zinc-500">projeto excluído</div>
                                @else
                                    <flux:link :href="route('projects.show', $vote->message->project)" wire:navigate class="font-medium">{{ $vote->message->project->name }}</flux:link>
                                @endif
                                @if ($vote->message->version)
                                    <div class="text-xs text-zinc-500">versão {{ $vote->message->version->number }}</div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>{{ $vote->reason?->label() ?? '—' }}</flux:table.cell>
                            <flux:table.cell class="max-w-xs whitespace-normal">{{ $vote->comment ?? '—' }}</flux:table.cell>
                            <flux:table.cell class="max-w-xs whitespace-normal text-zinc-500">
                                {{ Str::limit($vote->message->content, 160) }}
                                @if ($vote->message->skillsUsed->isNotEmpty())
                                    <div class="mt-1 flex flex-wrap gap-1">
                                        @foreach ($vote->message->skillsUsed as $skill)
                                            <flux:badge size="sm" color="accent" icon="sparkles" icon:variant="micro" wire:key="vote-{{ $vote->id }}-skill-{{ $skill->id }}">{{ $skill->title }}</flux:badge>
                                        @endforeach
                                    </div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>
                                <div>{{ $vote->user->name }}</div>
                                <div class="text-xs text-zinc-500"><x-datetime :value="$vote->created_at" /></div>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <x-table-empty colspan="5" icon="hand-thumb-down">Nenhum 👎 no período.</x-table-empty>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card.body>
    </flux:card>
</x-admin.page>
