<div>
    <flux:tooltip content="Dados da empresa">
        <flux:modal.trigger name="data-access">
            <flux:button size="sm" variant="ghost" icon="circle-stack" aria-label="Dados da empresa" />
        </flux:modal.trigger>
    </flux:tooltip>

    <flux:modal name="data-access" class="w-full max-w-2xl">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Dados da empresa</flux:heading>
                <flux:text>Tabelas e relatórios dos sistemas da casa que o app pode ler, depois da aprovação de um admin. A IA só usa os aprovados.</flux:text>
            </div>

            @foreach (['dataset' => $this->datasets, 'named_query' => $this->queries] as $type => $sources)
                <div class="space-y-2">
                    <flux:heading size="sm">{{ $type === 'dataset' ? 'Tabelas' : 'Relatórios' }}</flux:heading>
                    @forelse ($sources as $source)
                        @php($status = $this->statuses[$type.':'.$source->id] ?? null)
                        <div class="flex items-start justify-between gap-4 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700" wire:key="{{ $type }}-{{ $source->id }}">
                            <div class="min-w-0">
                                <div class="font-medium">{{ $source->label }}</div>
                                @if ($source->description)
                                    <flux:text class="text-sm">{{ $source->description }}</flux:text>
                                @endif
                                <div class="mt-1 truncate font-mono text-xs text-zinc-500">
                                    @if ($type === 'dataset')
                                        {{ implode(', ', array_column($source->columns, 'name')) }}
                                    @else
                                        ({{ implode(', ', array_column($source->parameters, 'name')) }})
                                    @endif
                                </div>
                            </div>
                            <div class="shrink-0">
                                @if ($status)
                                    <flux:badge size="sm" :color="$status->color()">{{ $status->label() }}</flux:badge>
                                @endif
                                @if ($this->canRequest && $status !== App\Enums\GrantStatus::Approved && $status !== App\Enums\GrantStatus::Pending)
                                    <flux:button size="sm" wire:click="startRequest('{{ $type }}', {{ $source->id }})">Pedir acesso</flux:button>
                                @endif
                            </div>
                        </div>
                    @empty
                        <flux:text>Nenhum{{ $type === 'dataset' ? 'a tabela' : ' relatório' }} disponível.</flux:text>
                    @endforelse
                </div>
            @endforeach

            @unless ($this->canRequest)
                <flux:text class="text-sm">Só o dono do projeto pode pedir acesso.</flux:text>
            @endunless
        </div>
    </flux:modal>

    <flux:modal name="data-request" class="w-full max-w-md">
        <form wire:submit="request" class="space-y-5">
            <flux:heading size="lg">Pedir acesso</flux:heading>
            <flux:textarea wire:model="reason" label="Para que o app vai usar?" rows="3" placeholder="Listar os produtos ativos na tela de pedidos." />
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Enviar pedido</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
