{{--
    Where a dragged source card (x-admin.source-card) can be dropped: moves it to `folder` ('' is the
    root) through BrowsesSources::moveToFolder. While any card is dragged it shows a dashed outline, so
    every target is visible before the pointer gets there; under the pointer the outline turns solid.
--}}
@props(['folder'])

<div x-data="{ armed: false, over: 0 }"
    x-on:dragstart.window="armed = $event.dataTransfer.types.includes('application/x-source')"
    x-on:dragend.window="armed = false; over = 0"
    x-on:dragenter="armed && over++"
    x-on:dragleave="over > 0 && over--"
    x-on:dragover="armed && $event.preventDefault()"
    x-on:drop.prevent="armed = false; over = 0; $event.dataTransfer.getData('application/x-source') && $wire.moveToFolder(Number($event.dataTransfer.getData('application/x-source')), @js($folder))"
    x-bind:class="over > 0 ? 'outline-2 outline-accent' : (armed ? 'outline-2 outline-dashed outline-accent/50' : '')"
    {{ $attributes->class('rounded-lg outline-offset-2') }}>
    {{ $slot }}
</div>
