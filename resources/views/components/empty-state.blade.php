{{--
    A list with nothing in it yet: a small drawing of stacked rows (the middle one carries `icon`) on
    a faded grid, a heading, a line on what goes there, and an optional action in the slot.
--}}
@props(['icon' => 'inbox', 'heading' => null, 'text' => null])

<div {{ $attributes->class('relative isolate overflow-hidden rounded-lg px-6 py-10 text-center') }}>
    {{-- Grid backdrop, faded toward the edges. --}}
    <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10 bg-[linear-gradient(to_right,var(--color-zinc-200)_1px,transparent_1px),linear-gradient(to_bottom,var(--color-zinc-200)_1px,transparent_1px)] bg-size-[24px_24px] [mask-image:radial-gradient(ellipse_at_center,black,transparent_70%)] dark:bg-[linear-gradient(to_right,rgb(255_255_255/0.06)_1px,transparent_1px),linear-gradient(to_bottom,rgb(255_255_255/0.06)_1px,transparent_1px)]"></div>

    <div aria-hidden="true" class="pointer-events-none relative mx-auto h-28 w-56">
        {{-- Each row: its place, its stagger step, where it slides from (under the front row) and where it floats to. --}}
        @foreach ([
            ['inset-x-5 top-0 opacity-50', 1, '2rem', '3px'],
            ['inset-x-0 top-8 z-10 shadow-lg shadow-zinc-950/5', 0, '0.5rem', '-4px'],
            ['inset-x-5 top-16 opacity-50', 1, '-2rem', '-3px'],
        ] as [$row, $step, $from, $float])
            <div style="--t-empty-i: {{ $step }}; --t-empty-from: {{ $from }}; --t-empty-float: {{ $float }}" @class([
                't-empty-row absolute flex items-center gap-3 rounded-lg bg-white px-3 py-2 ring-1 ring-zinc-950/5 dark:bg-zinc-700 dark:ring-white/10',
                $row,
            ])>
                <div class="flex size-7 shrink-0 items-center justify-center rounded-md bg-zinc-50 ring-1 ring-zinc-950/5 dark:bg-zinc-800 dark:ring-white/10">
                    <flux:icon :icon="$icon" variant="mini" class="size-4 text-zinc-400 dark:text-zinc-400" />
                </div>
                <div class="flex-1 space-y-1.5">
                    <div class="h-1.5 w-4/5 rounded-full bg-zinc-200 dark:bg-white/15"></div>
                    <div class="h-1.5 w-1/2 rounded-full bg-zinc-100 dark:bg-white/10"></div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="mx-auto mt-6 max-w-sm">
        @if ($heading)
            <flux:heading>{{ $heading }}</flux:heading>
        @endif
        @if ($text)
            <flux:text @class(['text-balance', 'mt-1' => $heading])>{{ $text }}</flux:text>
        @endif
    </div>

    @if ($slot->isNotEmpty())
        <div class="mt-4 flex justify-center gap-2">{{ $slot }}</div>
    @endif
</div>
