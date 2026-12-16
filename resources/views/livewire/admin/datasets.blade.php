<x-admin.page title="Datasets">
    <x-slot:subtitle>Tabelas e views liberadas para os apps, só com as colunas escolhidas. No app: <code>api.dataset("nome")</code>.</x-slot:subtitle>
    <x-slot:actions>
        <flux:input wire:model.live.debounce.300ms="filters.search" icon="magnifying-glass" placeholder="Buscar datasets" clearable aria-label="Buscar datasets" class="sm:w-64" />
        <flux:button variant="primary" icon="plus" wire:click="create">Novo dataset</flux:button>
    </x-slot:actions>

    <x-admin.source-browser :route="route('admin.datasets')" title="Datasets" :heading="$listHeading"
        :count="$count" one="dataset" many="datasets" icon="table-cells"
        :connections="$this->connections" :folders="$this->folders" :folder="$this->folder"
        :browsing="$this->browsing" :filters-in-use="$this->filtersInUse" active="Ativos" inactive="Inativos">
        @foreach ($this->datasets as $dataset)
            <x-admin.source-card :source="$dataset" icon="table-cells" :folder="$this->folder === ''" wire:key="dataset-{{ $dataset->id }}"
                :meta="$dataset->connection->name.' · '.$dataset->source.' · '.count($dataset->columns).' '.(count($dataset->columns) === 1 ? 'coluna' : 'colunas')">
                <flux:dropdown position="bottom" align="end">
                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Ações de {{ $dataset->label }}" />
                    <flux:menu>
                        <flux:menu.item icon="pencil-square" wire:click="edit({{ $dataset->id }})">Editar</flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            </x-admin.source-card>
        @endforeach

        <x-slot:empty>
            <x-empty-state icon="table-cells" :heading="$this->folder === '' ? 'Nenhum dataset ainda' : 'Pasta vazia'"
                text="Libere uma tabela ou view com as colunas que os apps podem ler.">
                <flux:button size="sm" icon="plus" wire:click="create">Novo dataset</flux:button>
            </x-empty-state>
        </x-slot:empty>
    </x-admin.source-browser>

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
            <flux:autocomplete wire:model="form.folder" label="Pasta" placeholder="Sem pasta" icon="folder"
                description="Escolha uma pasta ou digite o nome de uma nova. Vazio deixa na raiz.">
                @foreach ($this->folders as $folder)
                    <flux:autocomplete.item>{{ $folder['name'] }}</flux:autocomplete.item>
                @endforeach
            </flux:autocomplete>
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
