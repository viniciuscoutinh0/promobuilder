<div class="mx-auto max-w-5xl space-y-6 p-6">
    <div class="flex items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">Conexões</flux:heading>
            <flux:text>Bancos da casa que os apps podem ler. Use sempre um login somente leitura e, se existir, a réplica de leitura.</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">Nova conexão</flux:button>
    </div>

    <flux:table>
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
                    <flux:table.cell align="end" class="space-x-1">
                        <flux:button size="sm" variant="ghost" icon="signal" wire:click="test({{ $connection->id }})">Testar</flux:button>
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $connection->id }})">Editar</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="text-center text-zinc-500">Nenhuma conexão ainda.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="connection-form" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $form->connectionId ? 'Editar conexão' : 'Nova conexão' }}</flux:heading>

            <flux:input wire:model="form.name" label="Nome" placeholder="ERP" />

            @if (count($drivers) > 1)
                <flux:select wire:model.live="form.driver" label="Tipo">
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
</div>
