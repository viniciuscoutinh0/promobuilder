{{-- A list with nothing in it yet: a dashed box with an optional icon, a heading and a line on what goes there. --}}
@props(['icon' => null, 'heading' => null, 'text' => null])

<div {{ $attributes->class('rounded-lg border border-dashed border-zinc-200 py-8 text-center dark:border-white/10') }}>
    @if ($icon)
        <flux:icon :icon="$icon" variant="solid" class="mx-auto size-8 text-zinc-300 dark:text-zinc-600" />
    @endif
    @if ($heading)
        <flux:heading class="mt-2">{{ $heading }}</flux:heading>
    @endif
    @if ($text)
        <flux:text @class(['mt-1' => $heading])>{{ $text }}</flux:text>
    @endif
    {{ $slot }}
</div>
