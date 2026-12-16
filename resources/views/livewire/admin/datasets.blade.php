<x-admin.page title="Datasets">
    <x-slot:subtitle>Tabelas e views liberadas para os apps, só com as colunas escolhidas. No app: <code>api.dataset("nome")</code>.</x-slot:subtitle>
    <x-slot:actions>
        <flux:button variant="primary" icon="plus" wire:click="create">Novo dataset</flux:button>
    </x-slot:actions>

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading>Datasets liberados</flux:card.heading>
            <flux:card.subheading><x-count :n="$this->datasets->count()" one="dataset" many="datasets" /></flux:card.subheading>
        </flux:card.header>
        <flux:card.body>
            <flux:table bleed>
                <flux:table.columns>
                    <flux:table.column>Nome</flux:table.column>
                    <flux:table.column>Origem</flux:table.column>
                    <flux:table.column>Colunas</flux:table.column>
                    <flux:table.column />
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->datasets as $dataset)
                        <flux:table.row :key="$dataset->id">
                            <flux:table.cell>
                                <div class="flex items-center gap-1.5 font-medium">
                                    {{ $dataset->label }}
                                    @if ($dataset->access() !== \App\Enums\SourceAccess::Approval)
                                        <flux:badge size="sm" :color="$dataset->access()->color()">{{ $dataset->access()->label() }}</flux:badge>
                                    @endif
                                </div>
                                <div class="font-mono text-xs text-zinc-500">{{ $dataset->name }}</div>
                            </flux:table.cell>
                            <flux:table.cell>{{ $dataset->connection->name }} · {{ $dataset->source }}</flux:table.cell>
                            <flux:table.cell class="max-w-xs truncate">
                                {{ implode(', ', array_column($dataset->columns, 'name')) }}
                                @unless ($dataset->is_active)
                                    <flux:badge size="sm" color="zinc" class="ms-1">Inativo</flux:badge>
                                @endunless
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Ações de {{ $dataset->label }}" />
                                    <flux:menu>
                                        <flux:menu.item icon="pencil-square" wire:click="edit({{ $dataset->id }})">Editar</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <x-table-empty colspan="4" icon="table-cells">Nenhum dataset ainda.</x-table-empty>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card.body>
    </flux:card>

    <flux:modal name="dataset-form" class="w-full max-w-xl">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $form->datasetId ? 'Editar dataset' : 'Novo dataset' }}</flux:heading>

            <flux:select variant="listbox" wire:model.live="form.db_connection_id" label="Conexão" placeholder="Escolha a conexão">
                @foreach ($this->connections as $connection)
                    <flux:select.option :value="$connection->id">{{ $connection->name }}</flux:select.option>
                @endforeach
            </flux:select>

            @if ($form->db_connection_id)
                <flux:select wire:model.live="form.source" label="Tabela ou view" placeholder="Escolha a origem" searchable variant="listbox">
                    @foreach ($this->sources as $source)
                        <flux:select.option :value="$source">{{ $source }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            @if ($this->sourceColumns !== [])
                <flux:checkbox.group wire:model="form.columns" label="Colunas expostas">
                    <div class="grid max-h-60 grid-cols-2 gap-2 overflow-y-auto overscroll-contain">
                        @foreach ($this->sourceColumns as $column => $type)
                            <flux:checkbox :value="$column" :label="$column" :description="$type->label()" />
                        @endforeach
                    </div>
                </flux:checkbox.group>
            @endif
            <flux:error name="form.columns" />

            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="form.name" label="Nome no SDK" placeholder="produtos_ativos" />
                <flux:input wire:model="form.label" label="Título" placeholder="Produtos ativos" />
            </div>
            <flux:textarea wire:model="form.description" label="Descrição" rows="2"
                description="Mostrada a quem pede acesso e enviada à IA junto com as colunas." />
            <x-admin.source-access />
            <flux:switch wire:model="form.is_active" label="Ativo" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Salvar</flux:button>
            </div>
        </form>
    </flux:modal>
</x-admin.page>
