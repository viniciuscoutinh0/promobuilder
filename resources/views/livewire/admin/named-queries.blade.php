<x-admin.page title="Queries">
    <x-slot:subtitle>SQL de leitura escrito pelo admin, com parâmetros. No app: <code>api.query("nome", { ... })</code>.</x-slot:subtitle>
    <x-slot:actions>
        <flux:input wire:model.live.debounce.300ms="filters.search" icon="magnifying-glass" placeholder="Buscar queries" clearable aria-label="Buscar queries" class="sm:w-64" />
        <flux:button variant="primary" icon="plus" wire:click="create">Nova query</flux:button>
    </x-slot:actions>

    <x-admin.source-browser :route="route('admin.queries')" title="Queries" :heading="$listHeading"
        :count="$count" one="query" many="queries" icon="command-line"
        :connections="$this->connections" :folders="$this->folders" :folder="$this->folder"
        :browsing="$this->browsing" :filters-in-use="$this->filtersInUse" active="Ativas" inactive="Inativas">
        @foreach ($this->queries as $query)
            <x-admin.source-card :source="$query" icon="command-line" inactive="Inativa" :folder="$this->folder === ''" wire:key="query-{{ $query->id }}"
                :meta="$query->connection->name.' · '.(implode(', ', array_column($query->parameters, 'name')) ?: 'sem parâmetros')">
                <flux:dropdown position="bottom" align="end">
                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Ações de {{ $query->label }}" />
                    <flux:menu>
                        <flux:menu.item icon="pencil-square" wire:click="edit({{ $query->id }})">Editar</flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            </x-admin.source-card>
        @endforeach

        <x-slot:empty>
            <x-empty-state icon="command-line" :heading="$this->folder === '' ? 'Nenhuma query ainda' : 'Pasta vazia'"
                text="Escreva um SQL de leitura, com parâmetros, para os apps chamarem pelo nome.">
                <flux:button size="sm" icon="plus" wire:click="create">Nova query</flux:button>
            </x-empty-state>
        </x-slot:empty>
    </x-admin.source-browser>

    <flux:modal name="query-form" flyout class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $form->queryId ? 'Editar query' : 'Nova query' }}</flux:heading>

            <flux:select variant="listbox" wire:model="form.db_connection_id" label="Conexão" placeholder="Escolha a conexão">
                @foreach ($this->connections as $connection)
                    <flux:select.option :value="$connection->id">{{ $connection->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="form.name" label="Nome no SDK" placeholder="vendas_por_loja" />
                <flux:input wire:model="form.label" label="Título" placeholder="Vendas por loja" />
            </div>
            <flux:textarea wire:model="form.description" label="Descrição" rows="2" />
            <flux:autocomplete wire:model="form.folder" label="Pasta" placeholder="Sem pasta" icon="folder"
                description="Escolha uma pasta ou digite o nome de uma nova. Vazio deixa na raiz.">
                @foreach ($this->folders as $folder)
                    <flux:autocomplete.item>{{ $folder['name'] }}</flux:autocomplete.item>
                @endforeach
            </flux:autocomplete>

            <flux:field>
                <flux:label>SQL</flux:label>
                <flux:description>Uma única leitura (SELECT ou WITH). Parâmetros com dois-pontos: :loja, :inicio.</flux:description>
                <div x-data="sqlEditor" x-intersect.once="start()" x-modelable="value" wire:model="form.sql" data-sql-editor
                    class="h-80 overflow-hidden rounded-lg border border-zinc-200 border-b-zinc-300/80 bg-white shadow-xs dark:border-white/10 dark:bg-white/10">
                    <div x-ref="editor" wire:ignore class="size-full"></div>
                </div>
                <flux:error name="form.sql" />
            </flux:field>

            <div class="space-y-2">
                <div class="flex items-center justify-between">
                    <flux:heading size="sm">Parâmetros</flux:heading>
                    <flux:button size="sm" variant="ghost" icon="sparkles" wire:click="detectParameters">Detectar no SQL</flux:button>
                </div>
                @forelse ($form->parameters as $index => $parameter)
                    <div class="grid grid-cols-3 items-center gap-3" wire:key="parameter-{{ $index }}">
                        <flux:input wire:model="form.parameters.{{ $index }}.name" readonly class="font-mono" />
                        <flux:select variant="listbox" wire:model="form.parameters.{{ $index }}.type">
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

            <x-admin.source-access />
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
