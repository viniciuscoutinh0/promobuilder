<div class="flex h-full min-h-0 bg-white dark:bg-zinc-800">
    {{-- Tables --}}
    <aside class="flex w-56 shrink-0 flex-col gap-3 border-e border-zinc-200 p-3 dark:border-zinc-700">
        @if (count($this->allowedEnvironments) > 1)
            <flux:radio.group variant="segmented" size="sm" :value="$environment" x-on:change="$wire.selectEnvironment($event.target.value)">
                @foreach ($this->allowedEnvironments as $option)
                    <flux:radio :value="$option->value" :label="$option->label()" />
                @endforeach
            </flux:radio.group>
        @else
            <flux:badge size="sm">{{ \App\Enums\AppEnvironment::from($environment)->label() }}</flux:badge>
        @endif

        <flux:navlist class="min-h-0 flex-1 overflow-y-auto">
            @forelse ($this->tables as $name => $schema)
                <flux:navlist.item wire:key="table-{{ $name }}" icon:variant="mini" icon="table-cells" :current="$name === $table" wire:click="selectTable({{ \Illuminate\Support\Js::from($name) }})">
                    {{ $name }}
                </flux:navlist.item>
            @empty
                <flux:text size="sm">O app ainda não tem tabelas.</flux:text>
            @endforelse
        </flux:navlist>

        <div class="space-y-1 text-xs text-zinc-500">
            <div>Uso: {{ \Illuminate\Support\Number::fileSize($this->usage['used'], precision: 1) }} de {{ $this->usage['max'] }} MB</div>
            @if ($this->canLimit && $this->isProduction)
                <flux:modal.trigger name="database-limit">
                    <flux:link as="button" class="text-xs">Alterar limite</flux:link>
                </flux:modal.trigger>
            @endif
        </div>

        @if ($this->isProduction)
            <div class="flex flex-col gap-1">
                <flux:modal.trigger name="database-backups">
                    <flux:button size="sm" variant="ghost" icon="archive-box">Backups</flux:button>
                </flux:modal.trigger>
                <flux:modal.trigger name="database-history">
                    <flux:button size="sm" variant="ghost" icon="clock">Histórico</flux:button>
                </flux:modal.trigger>
            </div>
        @endif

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
                            <flux:select variant="listbox" wire:model="newColumn" label="Coluna" placeholder="Escolha">
                                @foreach ($this->schema->columnNames() as $column)
                                    <flux:select.option :value="$column">{{ $column }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:select variant="listbox" wire:model="newOperator" label="Condição">
                                @foreach (\App\Enums\FilterOperator::forAppTables() as $operator)
                                    <flux:select.option :value="$operator->value">{{ $operator->label() }}</flux:select.option>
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
                            <flux:menu.checkbox wire:key="col-{{ $column }}" :checked="! in_array($column, $hiddenColumns, true)" wire:click="toggleColumn({{ \Illuminate\Support\Js::from($column) }})">
                                {{ $column }}
                            </flux:menu.checkbox>
                        @endforeach
                    </flux:menu>
                </flux:dropdown>

                @if ($this->canEditData)
                    <flux:modal.trigger name="database-add-row">
                        <flux:button size="sm" icon="plus">Adicionar linha</flux:button>
                    </flux:modal.trigger>
                    @if ($selected !== [])
                        <flux:button size="sm" variant="danger" icon="trash" wire:click="deleteSelected"
                            wire:confirm="Excluir {{ count($selected) }} linha(s){{ $this->isProduction ? ' de produção' : '' }}?">
                            Excluir ({{ count($selected) }})
                        </flux:button>
                    @endif
                @endif
                {{-- Hick's Law: the frequent table actions stay in the row; the occasional ones go behind a menu. --}}
                <flux:dropdown position="bottom" align="end">
                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Mais ações da tabela" />
                    <flux:menu>
                        <flux:menu.item icon="arrow-path" wire:click="$refresh">Atualizar</flux:menu.item>
                        <flux:menu.item icon="information-circle" wire:click="$toggle('showSchema')">{{ $showSchema ? 'Esconder schema' : 'Ver schema' }}</flux:menu.item>
                        <flux:menu.separator />
                        <flux:menu.item icon="arrow-down-tray" wire:click="exportCsv">Exportar CSV</flux:menu.item>
                        @if ($this->canDownload)
                            <flux:menu.item icon="circle-stack" wire:click="downloadDatabase">Baixar .sqlite</flux:menu.item>
                        @endif
                    </flux:menu>
                </flux:dropdown>
            </div>

            @if ($this->canEditData && $this->isProduction)
                <div class="border-b border-amber-200 bg-amber-50 px-3 py-1.5 text-xs text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200">
                    Você está editando dados de produção. Toda mudança fica registrada no histórico. Clique duas vezes numa célula para editar.
                </div>
            @elseif ($this->canEditData)
                <div class="border-b border-zinc-200 px-3 py-1.5 text-xs text-zinc-500 dark:border-zinc-700">Clique duas vezes numa célula para editar.</div>
            @endif

            @if ($filters !== [])
                <div class="flex flex-wrap gap-2 border-b border-zinc-200 px-3 py-2 dark:border-zinc-700">
                    @foreach ($filters as $index => $filter)
                        <flux:badge size="sm" wire:key="filter-{{ $index }}">
                            {{ $filter['column'] }} {{ \App\Enums\FilterOperator::tryFrom($filter['operator'])?->label() ?? $filter['operator'] }} {{ $filter['value'] }}
                            <flux:badge.close wire:click="removeFilter({{ $index }})" aria-label="Remover o filtro de {{ $filter['column'] }}" />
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
                            @if ($this->canEditData)
                                <th class="w-8 border-b border-zinc-200 px-3 py-2 dark:border-zinc-700"></th>
                            @endif
                            @foreach ($this->visibleColumns as $column)
                                <th class="whitespace-nowrap border-b border-zinc-200 px-3 py-2 font-medium dark:border-zinc-700" wire:key="head-{{ $column }}">
                                    <button type="button" class="inline-flex items-center gap-1" wire:click="sortBy({{ \Illuminate\Support\Js::from($column) }})">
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
                            <tr class="border-b border-zinc-100 dark:border-zinc-700/50" wire:key="row-{{ $environment }}-{{ $table }}-{{ $row['id'] ?? $loop->index }}">
                                @if ($this->canEditData)
                                    <td class="px-3 py-1.5"><input type="checkbox" value="{{ $row['id'] }}" wire:model.live="selected" class="rounded" aria-label="Selecionar linha {{ $row['id'] }}"></td>
                                @endif
                                @foreach ($this->visibleColumns as $column)
                                    @php($editable = $this->canEditData && in_array($column, $this->editableColumns, true))
                                    <td class="max-w-xs truncate px-3 py-1.5 font-mono text-xs" title="{{ $row[$column] ?? '' }}"
                                        @if ($editable)
                                            x-data="{ editing: false, original: @js($row[$column] === null ? '' : (string) $row[$column]), value: '',
                                                commit() { if (! this.editing) return; this.editing = false; if (this.value !== this.original) $wire.updateCell({{ (int) $row['id'] }}, @js($column), this.value) } }"
                                            x-on:dblclick="value = original; editing = true; $nextTick(() => $refs.input.focus())"
                                        @endif>
                                        @if ($editable)
                                            <template x-if="editing">
                                                <input x-ref="input" x-model="value" class="w-full rounded border border-zinc-300 px-1 dark:border-zinc-600 dark:bg-zinc-900"
                                                    x-on:keydown.enter="commit()" x-on:keydown.escape="editing = false" x-on:blur="commit()">
                                            </template>
                                        @endif
                                        <span @if ($editable) x-show="! editing" @endif>
                                            @if (($row[$column] ?? null) === null)
                                                <span class="text-zinc-400">—</span>
                                            @else
                                                {{ $row[$column] }}
                                            @endif
                                        </span>
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ max(1, count($this->visibleColumns) + ($this->canEditData ? 1 : 0)) }}" class="px-3 py-8 text-center text-zinc-500">Nenhuma linha.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @php($total = $this->rows['total'])
            <div class="flex items-center justify-between gap-3 border-t border-zinc-200 px-3 py-2 text-sm dark:border-zinc-700">
                <div class="flex items-center gap-2">
                    <flux:text size="sm">Linhas por página</flux:text>
                    <flux:select variant="listbox" size="sm" wire:model.live="perPage" class="w-20">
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

    <flux:modal name="database-add-row" class="w-full max-w-lg">
        <form wire:submit="addRow" class="space-y-4">
            <div>
                <flux:heading size="lg">Adicionar linha em {{ $table }}</flux:heading>
                <flux:text>id, owner_id e datas são preenchidos pela plataforma. Campo vazio grava NULL.</flux:text>
            </div>
            @foreach ($this->editableColumns as $column)
                <flux:input wire:model="newRow.{{ $column }}" :label="$column" wire:key="new-{{ $column }}" />
            @endforeach
            <flux:error name="newRow" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Adicionar</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="database-backups" class="w-full max-w-lg">
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">Backups de produção</flux:heading>
                <flux:text>Uma cópia por noite, guardada por {{ config('promobuilder.app_databases.backup_days') }} dias. Restaurar guarda antes o estado atual como outro backup.</flux:text>
            </div>
            @forelse ($this->snapshots as $snapshot)
                <div class="flex items-center justify-between gap-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700" wire:key="snapshot-{{ $snapshot['name'] }}">
                    <div class="min-w-0">
                        <div class="truncate font-mono text-sm">{{ $snapshot['name'] }}</div>
                        <flux:text size="sm">{{ $snapshot['takenAt']?->timezone(config('app.timezone'))->format('d/m/Y H:i') }} · {{ \Illuminate\Support\Number::fileSize($snapshot['size'], precision: 1) }}</flux:text>
                    </div>
                    @if ($this->canRestore)
                        <flux:button size="sm" wire:click="restoreSnapshot({{ \Illuminate\Support\Js::from($snapshot['name']) }})"
                            wire:confirm="Restaurar este backup em produção? As mudanças feitas depois dele saem do app (o estado atual vira um backup).">Restaurar</flux:button>
                    @endif
                </div>
            @empty
                <flux:text>Ainda não há backups. O primeiro sai na próxima madrugada.</flux:text>
            @endforelse
        </div>
    </flux:modal>

    <flux:modal name="database-history" class="w-full max-w-2xl">
        <div class="space-y-4">
            <flux:heading size="lg">Histórico de produção</flux:heading>
            @forelse ($this->audits as $audit)
                <div class="rounded-lg border border-zinc-200 p-3 text-sm dark:border-zinc-700" wire:key="audit-{{ $audit->id }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span><strong>{{ $audit->user?->name ?? 'Usuário removido' }}</strong> · {{ $audit->action->label() }}{{ $audit->table_name ? ' · '.$audit->table_name : '' }}{{ $audit->row_id ? ' #'.$audit->row_id : '' }}</span>
                        <flux:text size="sm">{{ $audit->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</flux:text>
                    </div>
                    @if ($audit->before || $audit->after)
                        <div class="mt-2 grid gap-2 font-mono text-xs sm:grid-cols-2">
                            @if ($audit->before)<pre class="overflow-x-auto rounded bg-zinc-50 p-2 dark:bg-zinc-900">{{ json_encode($audit->before, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>@endif
                            @if ($audit->after)<pre class="overflow-x-auto rounded bg-zinc-50 p-2 dark:bg-zinc-900">{{ json_encode($audit->after, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>@endif
                        </div>
                    @endif
                </div>
            @empty
                <flux:text>Nenhuma mudança registrada.</flux:text>
            @endforelse
        </div>
    </flux:modal>

    @if ($this->canLimit)
        <flux:modal name="database-limit" class="w-full max-w-sm">
            <form wire:submit="saveLimit" class="space-y-4">
                <flux:heading size="lg">Limite do banco de produção</flux:heading>
                <flux:input wire:model="limitMegabytes" type="number" min="1" label="Megabytes" :placeholder="(string) config('promobuilder.app_databases.max_megabytes.production')" />
                <flux:text size="sm">Vazio volta ao padrão da plataforma.</flux:text>
                <div class="flex justify-end"><flux:button type="submit" variant="primary">Salvar</flux:button></div>
            </form>
        </flux:modal>
    @endif
</div>
