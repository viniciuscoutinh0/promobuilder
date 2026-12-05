<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<x-partials.head :title="$title ?? null" />

{{-- Sidebar layout (docs/design.md, "Layout inspirado no Lovable"). Pages own their padding; the
     project page asks for a compact sidebar (layoutData compactSidebar). --}}
<x-partials.body>
    @auth
        <livewire:navigation.sidebar :compact="$compactSidebar ?? false" />
    @endauth

    <flux:main class="p-0! {{ ($compactSidebar ?? false) ? 'h-[calc(100dvh-3.5rem-env(safe-area-inset-top,0px))] overflow-hidden lg:h-dvh' : '' }}">
        {{ $slot }}
    </flux:main>

    @persist('toast')
        <flux:toast />
    @endpersist
</x-partials.body>

</html>
