{{-- One item of a Mais tab list (Dados da empresa, Habilidades): a raised tile with an icon, a name
     cut to one line (whole on hover), a small `meta` after it and one line of `text`. The slot holds
     the actions on the right; `badges` sits next to the name. `hint` (the text itself by default) shows
     on hovering the text line only, so it never covers the actions' tooltips. Lay tiles out with <x-tile.grid>. --}}
@props(['icon', 'heading', 'meta' => null, 'text' => null, 'hint' => null, 'mono' => false])

<div {{ $attributes->class('t-enter flex items-center gap-3 rounded-lg bg-white p-2.5 shadow-xs ring-1 ring-zinc-950/5 dark:bg-zinc-800 dark:ring-white/10') }}>
    <div class="flex size-9 shrink-0 items-center justify-center rounded-md bg-zinc-100 text-zinc-500 dark:bg-white/10 dark:text-zinc-300">
        <flux:icon :icon="$icon" variant="mini" />
    </div>
    <div class="min-w-0 flex-1">
        <div class="flex items-center gap-1.5">
            <span @class(['truncate text-sm font-medium', 'font-mono' => $mono]) title="{{ $heading }}">{{ $heading }}</span>
            @if ($meta)
                <span class="shrink-0 text-xs text-zinc-500">{{ $meta }}</span>
            @endif
            {{ $badges ?? '' }}
        </div>
        @if ($text)
            <flux:text class="truncate text-xs" title="{{ $hint ?? $text }}">{{ $text }}</flux:text>
        @endif
    </div>
    @if ($slot->hasActualContent())
        <div class="flex shrink-0 items-center gap-1.5">{{ $slot }}</div>
    @endif
</div>
