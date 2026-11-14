<div class="flex h-full min-h-0 bg-white dark:bg-zinc-800">
    {{-- Tables --}}
    <aside class="flex w-56 shrink-0 flex-col gap-3 border-e border-zinc-200 p-3 dark:border-zinc-700">
        @if (count($this->allowedEnvironments) > 1)
            <flux:radio.group variant="segmented" size="sm" :value="$environment" x-on:change="$wire.selectEnvironment($event.target.value)">
                <flux:radio value="preview" label="Preview" />
                <flux:radio value="production" label="Produção" />
            </flux:radio.group>
        @else
            <flux:badge size="sm">{{ $environment === 'production' ? 'Produção' : 'Preview' }}</flux:badge>
        @endif

        <flux:navlist class="min-h-0 flex-1 overflow-y-auto">
            @forelse ($this->tables as $name => $schema)
                <flux:navlist.item wire:key="table-{{ $name }}" icon="table-cells" :current="$name === $table" wire:click="selectTable('{{ $name }}')">
                    {{ $name }}
                </flux:navlist.item>
            @empty
                <flux:text size="sm">O app ainda não tem tabelas.</flux:text>
            @endforelse
        </flux:navlist>

        @if ($this->canReset && $this->tables !== [])
            <flux:button size="sm" variant="ghost" icon="arrow-path-rounded-square" wire:click="resetPreview"
                wire:confirm="Apagar todos os dados do preview e voltar às linhas iniciais das migrations?">
                Resetar dados do preview
            </flux:button>
        @endif
    </aside>

    {{-- Rows --}}
    <section class="flex min-w-0 flex-1 flex-col">
        @if ($this->schema)
            <div class="flex flex-wrap items-center gap-2 border-b border-zinc-200 p-3 dark:border-zinc-700">
                <flux:heading class="me-2 font-mono">{{ $this->schema->name }}</flux:heading>

                <flux:dropdown>
                    <flux:button size="sm" icon="funnel">Filtro</flux:button>
                    <flux:popover class="w-72">
                        <form wire:submit="addFilter" class="space-y-3">
                            <flux:select wire:model="newColumn" label="Coluna" placeholder="Escolha">
                                @foreach ($this->schema->columnNames() as $column)
                                    <flux:select.option :value="$column">{{ $column }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:select wire:model="newOperator" label="Condição">
                                @foreach (['eq' => 'igual a', 'ne' => 'diferente de', 'gt' => 'maior que', 'gte' => 'maior ou igual a', 'lt' => 'menor que', 'lte' => 'menor ou igual a', 'contains' => 'contém', 'startsWith' => 'começa com', 'in' => 'um destes (vírgula)', 'isNull' => 'está vazio (sim/não)'] as $operator => $label)
                                    <flux:select.option :value="$operator">{{ $label }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:input wire:model="newValue" label="Valor" />
                            <flux:button type="submit" size="sm" variant="primary" class="w-full">Aplicar</flux:button>
                        </form>
                    </flux:popover>
                </flux:dropdown>

                <flux:dropdown>
                    <flux:button size="sm" icon="view-columns">Colunas</flux:button>
                    <flux:menu>
                        @foreach ($this->schema->columnNames() as $column)
                            <flux:menu.checkbox wire:key="col-{{ $column }}" :checked="! in_array($column, $hiddenColumns, true)" wire:click="toggleColumn('{{ $column }}')">
                                {{ $column }}
                            </flux:menu.checkbox>
                        @endforeach
                    </flux:menu>
                </flux:dropdown>

                <flux:button size="sm" icon="arrow-path" wire:click="$refresh">Atualizar</flux:button>
                <flux:button size="sm" icon="arrow-down-tray" wire:click="exportCsv">Exportar CSV</flux:button>
                @if ($this->canDownload)
                    <flux:button size="sm" icon="circle-stack" wire:click="downloadDatabase">Baixar .sqlite</flux:button>
                @endif
                <flux:button size="sm" variant="ghost" icon="information-circle" wire:click="$toggle('showSchema')">Schema</flux:button>
            </div>

            @if ($filters !== [])
                <div class="flex flex-wrap gap-2 border-b border-zinc-200 px-3 py-2 dark:border-zinc-700">
                    @foreach ($filters as $index => $filter)
                        <flux:badge size="sm" wire:key="filter-{{ $index }}">
                            {{ $filter['column'] }} {{ $filter['operator'] }} {{ $filter['value'] }}
                            <flux:badge.close wire:click="removeFilter({{ $index }})" />
                        </flux:badge>
                    @endforeach
                </div>
            @endif

            @if ($showSchema)
                <div class="space-y-2 border-b border-zinc-200 p-3 font-mono text-xs dark:border-zinc-700">
                    @foreach ($this->schema->columns as $column)
                        <div wire:key="schema-{{ $column['name'] }}">
                            <span class="font-semibold">{{ $column['name'] }}</span> {{ $column['type'] }}{{ $column['primaryKey'] ? ' PRIMARY KEY' : '' }}{{ $column['notNull'] ? ' NOT NULL' : '' }}{{ $column['default'] !== null ? ' DEFAULT '.$column['default'] : '' }}
                        </div>
                    @endforeach
                    @foreach ($this->schema->indexes as $index)
                        <div class="text-zinc-500" wire:key="index-{{ $index['name'] }}">{{ $index['unique'] ? 'UNIQUE ' : '' }}INDEX {{ $index['name'] }} ({{ implode(', ', $index['columns']) }})</div>
                    @endforeach
                </div>
            @endif

            <div class="min-h-0 flex-1 overflow-auto">
                <table class="w-full text-left text-sm">
                    <thead class="sticky top-0 bg-zinc-50 dark:bg-zinc-900">
                        <tr>
                            @foreach ($this->visibleColumns as $column)
                                <th class="whitespace-nowrap border-b border-zinc-200 px-3 py-2 font-medium dark:border-zinc-700" wire:key="head-{{ $column }}">
                                    <button type="button" class="inline-flex items-center gap-1" wire:click="sortBy('{{ $column }}')">
                                        {{ $column }}
                                        @if ($orderBy === $column)
                                            <flux:icon :name="$order === 'asc' ? 'chevron-up' : 'chevron-down'" variant="micro" />
                                        @endif
                                    </button>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->rows['rows'] as $row)
                            <tr class="border-b border-zinc-100 dark:border-zinc-700/50" wire:key="row-{{ $row['id'] ?? $loop->index }}">
                                @foreach ($this->visibleColumns as $column)
                                    <td class="max-w-xs truncate px-3 py-1.5 font-mono text-xs" title="{{ $row[$column] ?? '' }}">
                                        @if (($row[$column] ?? null) === null)
                                            <span class="text-zinc-400">—</span>
                                        @else
                                            {{ $row[$column] }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ max(1, count($this->visibleColumns)) }}" class="px-3 py-8 text-center text-zinc-500">Nenhuma linha.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @php($total = $this->rows['total'])
            <div class="flex items-center justify-between gap-3 border-t border-zinc-200 px-3 py-2 text-sm dark:border-zinc-700">
                <div class="flex items-center gap-2">
                    <flux:text size="sm">Linhas por página</flux:text>
                    <flux:select size="sm" wire:model.live="perPage" class="w-20">
                        @foreach (\App\Livewire\Projects\Database::PAGE_SIZES as $size)
                            <flux:select.option :value="$size">{{ $size }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <flux:text size="sm">{{ $total === 0 ? 0 : ($page - 1) * $perPage + 1 }}–{{ min($page * $perPage, $total) }} de {{ $total }}</flux:text>
                <div class="flex gap-1">
                    <flux:button size="sm" variant="ghost" icon="chevron-left" wire:click="previousPage" :disabled="$page === 1" aria-label="Página anterior" />
                    <flux:button size="sm" variant="ghost" icon="chevron-right" wire:click="nextPage" :disabled="$page * $perPage >= $total" aria-label="Próxima página" />
                </div>
            </div>
        @else
            <div class="flex flex-1 items-center justify-center p-8 text-center">
                <flux:text>O app ainda não tem tabelas neste ambiente. Peça no chat para guardar dados e a IA cria as tabelas.</flux:text>
            </div>
        @endif
    </section>
</div>
