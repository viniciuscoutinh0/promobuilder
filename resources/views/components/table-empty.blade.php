{{-- The one row of a flux:table with nothing to list: an x-empty-state across all `colspan` columns, the slot as its line. --}}
@props(['colspan', 'icon' => 'inbox', 'heading' => null])

<flux:table.row>
    <flux:table.cell :colspan="$colspan" class="whitespace-normal!">
        <x-empty-state class="py-8" :icon="$icon" :heading="$heading" :text="trim($slot)" />
    </flux:table.cell>
</flux:table.row>
