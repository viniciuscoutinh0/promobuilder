{{--
    The body of the datasets and queries pages (BrowsesSources): the filters, then one card with the
    open folder's subfolders as tiles and its sources as cards (the slot, each an <x-admin.source-card>).
    `count` is what the page counts (BrowsesSources::shownCount). `active` / `inactive`
    name the status filter's options, so each page keeps its own gender. `empty` shows when nothing exists
    yet; an empty folder shows `folderHint` and the `create` button.
--}}
@props([
    'route', 'title', 'heading', 'count', 'one', 'many', 'icon', 'folderHint',
    'connections', 'folders', 'folder', 'browsing', 'filtersInUse', 'active', 'inactive',
])

{{-- Search and filters sit in one row: they do one job, narrowing the list below. --}}
<div class="flex flex-wrap gap-2">
    <flux:input wire:model.live.debounce.300ms="filters.search" size="sm" icon="magnifying-glass" :placeholder="'Buscar '.$many" clearable :aria-label="'Buscar '.$many" class="sm:max-w-64" />
    <flux:select variant="listbox" size="sm" searchable wire:model.live="filters.connection" placeholder="Todas as conexões" aria-label="Conexão" class="sm:max-w-56">
        <flux:select.option value="">Todas as conexões</flux:select.option>
        @foreach ($connections as $connection)
            <flux:select.option :value="$connection->id">{{ $connection->name }}</flux:select.option>
        @endforeach
    </flux:select>
    <flux:select variant="listbox" size="sm" wire:model.live="filters.status" placeholder="Qualquer status" aria-label="Status" class="sm:max-w-44">
        <flux:select.option value="">Qualquer status</flux:select.option>
        <flux:select.option :value="\App\Enums\SourceStatus::Active->value">{{ $active }}</flux:select.option>
        <flux:select.option :value="\App\Enums\SourceStatus::Inactive->value">{{ $inactive }}</flux:select.option>
    </flux:select>
    <flux:select variant="listbox" size="sm" wire:model.live="filters.access" placeholder="Qualquer acesso" aria-label="Acesso" class="sm:max-w-44">
        <flux:select.option value="">Qualquer acesso</flux:select.option>
        @foreach (\App\Enums\SourceAccess::cases() as $access)
            <flux:select.option :value="$access->value">{{ $access->label() }}</flux:select.option>
        @endforeach
    </flux:select>
</div>

<flux:card body="inset" variant="soft">
    <flux:card.header>
        <flux:card.heading>
            @if ($folder !== '')
                {{-- Dropping a card on the path moves it out of the folder, to the root. --}}
                <x-admin.folder-drop folder="" class="inline-block">
                    <flux:breadcrumbs>
                        <flux:breadcrumbs.item :href="$route" wire:navigate>{{ $title }}</flux:breadcrumbs.item>
                        <flux:breadcrumbs.item>{{ $heading }}</flux:breadcrumbs.item>
                    </flux:breadcrumbs>
                </x-admin.folder-drop>
            @else
                {{ $heading }}
            @endif
        </flux:card.heading>
        <flux:card.subheading><x-count :n="$count" :one="$one" :many="$many" /></flux:card.subheading>
        <flux:card.actions>
            @if ($filtersInUse > 0)
                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="clearFilters">Limpar filtros</flux:button>
            @endif
            @if ($folder !== '')
                <flux:dropdown position="bottom" align="end">
                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Ações da pasta {{ $folder }}" />
                    <flux:menu>
                        <flux:menu.item icon="trash" variant="danger" wire:click="deleteFolder"
                            wire:confirm="Excluir a pasta “{{ $folder }}”? O que está nela volta para a raiz; nada é apagado.">Excluir pasta</flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            @endif
        </flux:card.actions>
    </flux:card.header>
    <flux:card.body>
        @php($showFolders = $browsing && $folder === '' && $folders !== [])
        {{-- Folders and loose sources are two groups; name them only when both are on screen. --}}
        @php($labelGroups = $showFolders && $slot->hasActualContent())

        @if ($showFolders)
            @if ($labelGroups)
                <flux:text class="px-3 pt-3 text-xs font-medium">Pastas</flux:text>
            @endif
            <x-tile.grid class="@4xl:grid-cols-3">
                @foreach ($folders as ['name' => $name, 'total' => $total])
                    <x-admin.folder-drop :folder="$name" wire:key="folder-{{ $name }}">
                        <button type="button" wire:click="openFolder(@js($name))"
                            class="w-full rounded-lg text-start transition-transform duration-(--duration-quick) ease-(--ease-out) focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent active:scale-98">
                            <x-tile icon="folder" :heading="$name" :text="$total === 0 ? 'Vazia' : $total.' '.($total === 1 ? $one : $many)"
                                class="transition-shadow duration-(--duration-quick) ease-(--ease-out) hover:shadow-sm hover:ring-zinc-950/10 dark:hover:ring-white/20" />
                        </button>
                    </x-admin.folder-drop>
                @endforeach
            </x-tile.grid>
        @endif

        @if ($slot->hasActualContent())
            @if ($labelGroups)
                <flux:text class="px-3 pt-1 text-xs font-medium">Sem pasta</flux:text>
            @endif
            <x-tile.grid class="@4xl:grid-cols-3">{{ $slot }}</x-tile.grid>
        @elseif (! $browsing)
            <x-empty-state :icon="$icon" heading="Nada encontrado" text="Nenhum resultado com essa busca e esses filtros.">
                <flux:button size="sm" wire:click="clearFilters">Limpar busca e filtros</flux:button>
            </x-empty-state>
        @elseif ($folder !== '')
            <x-empty-state icon="folder-open" heading="Pasta vazia" :text="$folderHint">
                {{ $create }}
            </x-empty-state>
        @elseif ($folders === [])
            {{ $empty }}
        @endif
    </flux:card.body>
</flux:card>

<flux:modal name="folder-form" class="w-full max-w-sm">
    <form wire:submit="createFolder" class="space-y-5">
        <div>
            <flux:heading size="lg">Nova pasta</flux:heading>
            <flux:text class="mt-1">Depois, arraste os cartões para dentro dela.</flux:text>
        </div>
        <flux:input wire:model="newFolder" label="Nome" placeholder="Vendas" icon="folder" maxlength="80" />
        <div class="flex justify-end gap-2">
            <flux:modal.close>
                <flux:button variant="ghost">Cancelar</flux:button>
            </flux:modal.close>
            <flux:button type="submit" variant="primary">Criar pasta</flux:button>
        </div>
    </form>
</flux:modal>
