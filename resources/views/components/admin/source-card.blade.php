{{--
    One dataset or named query on its admin page: name, SDK name, description, badges, and a footer
    `meta` line (where it reads from). Drag it onto a folder (x-admin.folder-drop) to move it: it fades
    while dragged, so the hand shows what it holds. Its menu
    holds the slot's items and "Mover para", the same move by keyboard. `folder` shows the folder it
    sits in, for results that span folders.
--}}
@props(['source', 'icon', 'meta', 'folders', 'folder' => false, 'inactive' => 'Inativo'])

<div draggable="true" x-data="{ dragging: false }"
    x-on:dragstart="$event.dataTransfer.setData('application/x-source', '{{ $source->id }}'); $event.dataTransfer.effectAllowed = 'move'; dragging = true"
    x-on:dragend="dragging = false"
    x-bind:class="dragging && 'opacity-40'"
    {{ $attributes->class('t-enter flex min-w-0 cursor-grab flex-col gap-3 rounded-lg bg-white p-3.5 shadow-xs ring-1 ring-zinc-950/5 transition-[box-shadow,opacity] duration-(--duration-quick) ease-(--ease-out) hover:shadow-sm hover:ring-zinc-950/10 active:cursor-grabbing dark:bg-zinc-800 dark:ring-white/10 dark:hover:ring-white/20') }}>
    <div class="flex items-start gap-3">
        <div class="flex size-9 shrink-0 items-center justify-center rounded-md bg-zinc-100 text-zinc-500 dark:bg-white/10 dark:text-zinc-300">
            <flux:icon :icon="$icon" variant="mini" />
        </div>
        <div class="min-w-0 flex-1">
            <div class="truncate text-sm font-medium text-zinc-800 dark:text-white" title="{{ $source->label }}">{{ $source->label }}</div>
            <div class="truncate font-mono text-xs text-zinc-500" title="{{ $source->name }}">{{ $source->name }}</div>
        </div>
        <flux:dropdown position="bottom" align="end">
            <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Ações de {{ $source->label }}" />
            <flux:menu>
                {{ $slot }}
                <flux:menu.submenu heading="Mover para" icon="folder-arrow-down">
                    @if ($source->folder !== null)
                        <flux:menu.item icon="home" wire:click="moveToFolder({{ $source->id }}, '')">Raiz</flux:menu.item>
                    @endif
                    @foreach ($folders as ['name' => $name])
                        @continue($name === $source->folder)
                        <flux:menu.item icon="folder" wire:click="moveToFolder({{ $source->id }}, @js($name))">{{ $name }}</flux:menu.item>
                    @endforeach
                    @if ($folders === [])
                        <flux:menu.item disabled>Nenhuma pasta ainda</flux:menu.item>
                    @endif
                </flux:menu.submenu>
            </flux:menu>
        </flux:dropdown>
    </div>

    @if ($source->description)
        <flux:text class="line-clamp-2 text-xs" title="{{ $source->description }}">{{ $source->description }}</flux:text>
    @endif

    <div class="mt-auto flex min-w-0 flex-wrap items-center gap-1.5">
        @if ($source->access() !== \App\Enums\SourceAccess::Approval)
            <flux:badge size="sm" :color="$source->access()->color()">{{ $source->access()->label() }}</flux:badge>
        @endif
        @unless ($source->is_active)
            <flux:badge size="sm" color="zinc">{{ $inactive }}</flux:badge>
        @endunless
        @if ($folder && $source->folder !== null)
            <flux:badge size="sm" color="zinc" icon="folder">{{ $source->folder }}</flux:badge>
        @endif
        <span class="min-w-0 flex-1 truncate text-xs text-zinc-500" title="{{ $meta }}">{{ $meta }}</span>
    </div>
</div>
