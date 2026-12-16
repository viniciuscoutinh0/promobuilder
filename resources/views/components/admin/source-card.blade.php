{{--
    One dataset or named query on its admin page: name, SDK name, description, badges, and a footer
    `meta` line (where it reads from). The slot holds the actions dropdown. `folder` shows the folder
    it sits in, for search results that span folders.
--}}
@props(['source', 'icon', 'meta', 'folder' => false, 'inactive' => 'Inativo'])

<div {{ $attributes->class('t-enter flex min-w-0 flex-col gap-3 rounded-lg bg-white p-3.5 shadow-xs ring-1 ring-zinc-950/5 dark:bg-zinc-800 dark:ring-white/10') }}>
    <div class="flex items-start gap-3">
        <div class="flex size-9 shrink-0 items-center justify-center rounded-md bg-zinc-100 text-zinc-500 dark:bg-white/10 dark:text-zinc-300">
            <flux:icon :icon="$icon" variant="mini" />
        </div>
        <div class="min-w-0 flex-1">
            <div class="truncate text-sm font-medium text-zinc-800 dark:text-white" title="{{ $source->label }}">{{ $source->label }}</div>
            <div class="truncate font-mono text-xs text-zinc-500" title="{{ $source->name }}">{{ $source->name }}</div>
        </div>
        {{ $slot }}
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
        @if ($folder && $source->folder)
            <flux:badge size="sm" color="zinc" icon="folder">{{ $source->folder }}</flux:badge>
        @endif
        <span class="min-w-0 flex-1 truncate text-xs text-zinc-500" title="{{ $meta }}">{{ $meta }}</span>
    </div>
</div>
