<x-admin.page title="Conexões" subtitle="Bancos da casa que os apps podem ler. Use sempre um login somente leitura e, se existir, a réplica de leitura.">
    <x-slot:actions>
        <flux:button variant="primary" icon="plus" wire:click="create">Nova conexão</flux:button>
    </x-slot:actions>

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading>Bancos conectados</flux:card.heading>
            <flux:card.subheading><x-count :n="$this->connections->count()" one="conexão" many="conexões" /></flux:card.subheading>
        </flux:card.header>
        <flux:card.body>
            <flux:table bleed>
                <flux:table.columns>
                    <flux:table.column>Nome</flux:table.column>
                    <flux:table.column>Servidor</flux:table.column>
                    <flux:table.column>Banco</flux:table.column>
                    <flux:table.column align="end">Datasets</flux:table.column>
                    <flux:table.column align="end">Queries</flux:table.column>
                    <flux:table.column />
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->connections as $connection)
                        <flux:table.row :key="$connection->id">
                            <flux:table.cell class="font-medium">
                                {{ $connection->name }}
                                @unless ($connection->is_active)
                                    <flux:badge size="sm" color="zinc" class="ms-1">Inativa</flux:badge>
                                @endunless
                            </flux:table.cell>
                            <flux:table.cell>{{ $connection->host }}{{ $connection->port ? ':'.$connection->port : '' }}</flux:table.cell>
                            <flux:table.cell>{{ $connection->database }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $connection->datasets_count }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $connection->named_queries_count }}</flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Ações de {{ $connection->name }}" />
                                    <flux:menu>
                                        <flux:menu.item icon="signal" wire:click="test({{ $connection->id }})">Testar</flux:menu.item>
                                        <flux:menu.item icon="pencil-square" wire:click="edit({{ $connection->id }})">Editar</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <x-table-empty colspan="6" icon="server-stack">Nenhuma conexão ainda.</x-table-empty>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card.body>
    </flux:card>

    <flux:modal name="connection-form" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $form->connectionId ? 'Editar conexão' : 'Nova conexão' }}</flux:heading>

            <flux:input wire:model="form.name" label="Nome" placeholder="ERP" />

            @if (count($drivers) > 1)
                <flux:select variant="listbox" wire:model.live="form.driver" label="Tipo">
                    @foreach ($drivers as $driver)
                        <flux:select.option :value="$driver->value">{{ $driver->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <div class="grid grid-cols-3 gap-3">
                <flux:input wire:model="form.host" label="Servidor" class="col-span-2" placeholder="sql01.promofarma.local" />
                <flux:input wire:model="form.port" type="number" label="Porta" />
            </div>
            <flux:input wire:model="form.database" label="Banco" />

            @if ($form->driver === 'sqlsrv')
                <div class="grid grid-cols-2 gap-3">
                    <flux:input wire:model="form.username" label="Login (somente leitura)" autocomplete="off" />
                    <flux:input wire:model="form.password" type="password" label="Senha" autocomplete="new-password"
                        :placeholder="$form->connectionId ? 'Manter a atual' : ''" viewable />
                </div>
                <flux:switch wire:model="form.encrypt" label="Criptografar a conexão" />
                <flux:switch wire:model="form.trust_server_certificate" label="Confiar no certificado do servidor" />
            @endif

            <flux:switch wire:model="form.is_active" label="Ativa" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Salvar</flux:button>
            </div>
        </form>
    </flux:modal>
</x-admin.page>
