{{-- The one row of a flux:table with nothing to list: a muted line across all `colspan` columns. --}}
@props(['colspan'])

<flux:table.row>
    <flux:table.cell :colspan="$colspan" class="text-center text-zinc-500">{{ $slot }}</flux:table.cell>
</flux:table.row>
