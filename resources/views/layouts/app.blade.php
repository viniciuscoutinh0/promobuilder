<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<x-partials.head :title="$title ?? null" />

{{-- Sidebar layout (docs/design.md, "Layout inspirado no Lovable"). Pages own their padding; the
     project page asks for a compact sidebar (layoutData compactSidebar). --}}
<x-partials.body>
    @auth
        <livewire:navigation.sidebar :compact="$compactSidebar ?? false" />
    @endauth

    <flux:main class="p-0! {{ ($compactSidebar ?? false) ? 'h-dvh overflow-hidden' : '' }}">
        {{ $slot }}
    </flux:main>

    @persist('toast')
        <flux:toast />
    @endpersist
</x-partials.body>

</html>
