<x-admin.page title="Acessos a dados" subtitle="Pedidos dos donos de projeto para usar datasets e queries nos apps.">
    <x-slot:actions class="w-48 shrink-0">
        <flux:select variant="listbox" wire:model.live="filters.status">
            @foreach ($statuses as $status)
                <flux:select.option :value="$status->value">{{ $status->label() }}</flux:select.option>
            @endforeach
        </flux:select>
    </x-slot:actions>

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading>Pedidos</flux:card.heading>
            <flux:card.subheading><x-count :n="$this->grants->total()" one="pedido" many="pedidos" /></flux:card.subheading>
            <flux:card.actions>
                <flux:badge size="sm" :color="$status->color()">{{ $status->label() }}</flux:badge>
            </flux:card.actions>
        </flux:card.header>
        <flux:card.body>
            <flux:table bleed :paginate="$this->grants">
                <flux:table.columns>
                    <flux:table.column>Projeto</flux:table.column>
                    <flux:table.column>Dado</flux:table.column>
                    <flux:table.column>Motivo</flux:table.column>
                    <flux:table.column>Pedido</flux:table.column>
                    <flux:table.column />
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->grants as $grant)
                        <flux:table.row :key="$grant->id">
                            <flux:table.cell class="font-medium">{{ $grant->project->name }}</flux:table.cell>
                            <flux:table.cell>
                                @if ($grant->grantable)
                                    <div>{{ $grant->grantable->label }}</div>
                                    <div class="font-mono text-xs text-zinc-500">{{ \App\Enums\GrantableKind::from($grant->grantable_type)->label() }} · {{ $grant->grantable->name }}</div>
                                @else
                                    <span class="text-zinc-500">Removido</span>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell class="max-w-xs whitespace-normal">{{ $grant->reason }}</flux:table.cell>
                            <flux:table.cell>
                                <div>{{ $grant->requester?->name ?? '—' }}</div>
                                <div class="text-xs text-zinc-500"><x-datetime :value="$grant->created_at" /></div>
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Ações do pedido de {{ $grant->project->name }}" />
                                    <flux:menu>
                                        @if ($grant->status !== App\Enums\GrantStatus::Approved)
                                            <flux:menu.item icon="check" wire:click="approve({{ $grant->id }})">Aprovar</flux:menu.item>
                                        @endif
                                        @if ($grant->status !== App\Enums\GrantStatus::Rejected)
                                            @if ($grant->status !== App\Enums\GrantStatus::Approved)
                                                <flux:menu.separator />
                                            @endif
                                            <flux:menu.item icon="x-mark" variant="danger" wire:click="reject({{ $grant->id }})"
                                                wire:confirm="{{ $grant->status === App\Enums\GrantStatus::Approved ? 'Revogar o acesso? O app deixa de ler esse dado na hora.' : 'Recusar o pedido?' }}">
                                                {{ $grant->status === App\Enums\GrantStatus::Approved ? 'Revogar' : 'Recusar' }}
                                            </flux:menu.item>
                                        @endif
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <x-table-empty colspan="5">Nenhum pedido.</x-table-empty>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card.body>
    </flux:card>
</x-admin.page>
