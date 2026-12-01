<div class="mx-auto max-w-5xl space-y-6 p-6">
    <div class="flex items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">Queries</flux:heading>
            <flux:text>SQL de leitura escrito pelo admin, com parâmetros. No app: <code>api.query("nome", { ... })</code>.</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">Nova query</flux:button>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>Nome</flux:table.column>
            <flux:table.column>Conexão</flux:table.column>
            <flux:table.column>Parâmetros</flux:table.column>
            <flux:table.column />
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->queries as $query)
                <flux:table.row :key="$query->id">
                    <flux:table.cell>
                        <div class="font-medium">{{ $query->label }}</div>
                        <div class="font-mono text-xs text-zinc-500">{{ $query->name }}</div>
                    </flux:table.cell>
                    <flux:table.cell>{{ $query->connection->name }}</flux:table.cell>
                    <flux:table.cell class="font-mono text-xs">
                        {{ implode(', ', array_map(fn (array $p): string => $p['name'].': '.$p['type'], $query->parameters)) ?: '—' }}
                        @unless ($query->is_active)
                            <flux:badge size="sm" color="zinc" class="ms-1">Inativa</flux:badge>
                        @endunless
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $query->id }})">Editar</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4" class="text-center text-zinc-500">Nenhuma query ainda.</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="query-form" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $form->queryId ? 'Editar query' : 'Nova query' }}</flux:heading>

            <flux:select wire:model="form.db_connection_id" label="Conexão" placeholder="Escolha a conexão">
                @foreach ($this->connections as $connection)
                    <flux:select.option :value="$connection->id">{{ $connection->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="form.name" label="Nome no SDK" placeholder="vendas_por_loja" />
                <flux:input wire:model="form.label" label="Título" placeholder="Vendas por loja" />
            </div>
            <flux:textarea wire:model="form.description" label="Descrição" rows="2" />

            <flux:textarea wire:model="form.sql" label="SQL" rows="8" class="font-mono text-sm"
                description="Uma única leitura (SELECT ou WITH). Parâmetros com dois-pontos: :loja, :inicio." />

            <div class="space-y-2">
                <div class="flex items-center justify-between">
                    <flux:heading size="sm">Parâmetros</flux:heading>
                    <flux:button size="sm" variant="ghost" icon="sparkles" wire:click="detectParameters">Detectar no SQL</flux:button>
                </div>
                @forelse ($form->parameters as $index => $parameter)
                    <div class="grid grid-cols-3 items-center gap-3" wire:key="parameter-{{ $index }}">
                        <flux:input wire:model="form.parameters.{{ $index }}.name" readonly class="font-mono" />
                        <flux:select wire:model="form.parameters.{{ $index }}.type">
                            @foreach ($types as $type)
                                <flux:select.option :value="$type->value">{{ $type->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:checkbox wire:model="form.parameters.{{ $index }}.required" label="Obrigatório" />
                    </div>
                @empty
                    <flux:text>Nenhum parâmetro. Use “Detectar no SQL” depois de escrever a query.</flux:text>
                @endforelse
            </div>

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
