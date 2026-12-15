<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<x-partials.head :title="$title ?? null" />

{{-- Sidebar layout (docs/design.md, "Layout inspirado no Lovable"). Pages own their padding; the
     project page asks for a compact sidebar (layoutData compactSidebar). --}}
<x-partials.body class="lg:bg-zinc-50 dark:lg:bg-zinc-900">
    @auth
        <livewire:navigation.sidebar :compact="$compactSidebar ?? false" />
    @endauth

    {{-- From lg up the page is a rounded panel on the sidebar's surface that scrolls inside itself (Flux inset).
         The project page is not: its chat sits on that surface and its canvas is the panel. --}}
    <flux:main :inset="! ($compactSidebar ?? false)"
        class="p-0! {{ ($compactSidebar ?? false) ? 'h-[calc(100dvh-3.5rem-env(safe-area-inset-top,0px))] overflow-hidden lg:h-dvh' : 'lg:panel-edge' }}">
        {{ $slot }}
    </flux:main>

    @persist('toast')
        <flux:toast />
    @endpersist
</x-partials.body>

</html>
