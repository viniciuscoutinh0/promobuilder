@props(['title', 'subtitle' => null])

<div {{ $attributes->class('mx-auto max-w-6xl space-y-6 p-6') }}>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ $title }}</flux:heading>
            @if ($subtitle)
                <flux:text>{{ $subtitle }}</flux:text>
            @endif
        </div>
        @isset($actions)
            <div {{ $actions->attributes->class('flex max-w-full flex-wrap gap-2') }}>{{ $actions }}</div>
        @endisset
    </div>

    {{ $slot }}
</div>
