{{--
    Where a dragged source card (x-admin.source-card) can be dropped: moves it to `folder` ('' is the
    root) through BrowsesSources::moveToFolder, and rings itself while a card is over it.
--}}
@props(['folder'])

<div x-data="{ over: 0 }"
    x-on:dragenter="$event.dataTransfer.types.includes('application/x-source') && over++"
    x-on:dragleave="over > 0 && over--"
    x-on:dragover="$event.dataTransfer.types.includes('application/x-source') && $event.preventDefault()"
    x-on:drop.prevent="over = 0; $event.dataTransfer.getData('application/x-source') && $wire.moveToFolder(Number($event.dataTransfer.getData('application/x-source')), @js($folder))"
    x-bind:class="over > 0 && 'rounded-lg ring-2 ring-accent ring-offset-2 ring-offset-white dark:ring-offset-zinc-900'"
    {{ $attributes }}>
    {{ $slot }}
</div>
