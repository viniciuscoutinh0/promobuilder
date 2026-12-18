@props(['id' => null, 'name', 'turns', 'failed', 'cost', 'lastTurnAt' => null, 'current' => false])

{{-- A project in the list of the chat analysis: picking it opens its turns beside the list, or below it on a narrow screen, where it scrolls them into view. --}}
<li wire:key="chat-project-{{ $id ?? 'all' }}">
    <button type="button" wire:click="selectProject({{ $id ?? 'null' }})" @if ($current) aria-current="true" @endif
        x-on:click="matchMedia('(min-width: 64rem)').matches || document.getElementById('chat-turns')?.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })"
        @class([
            'w-full rounded-lg px-3 py-2 text-start transition-colors hover:bg-zinc-100 dark:hover:bg-zinc-700/50',
            'bg-zinc-100 dark:bg-zinc-700' => $current,
        ])>
        <span class="flex items-baseline justify-between gap-3">
            <span class="min-w-0 truncate text-sm font-medium text-zinc-800 dark:text-white" title="{{ $name }}">{{ $name }}</span>
            <x-usd :value="$cost" class="shrink-0 text-sm text-zinc-800 dark:text-white" />
        </span>
        <span class="mt-0.5 flex items-baseline justify-between gap-3 text-xs text-zinc-500">
            <span class="tabular-nums">
                <x-count :n="$turns" one="turno" many="turnos" />@if ($failed > 0) · <span class="text-red-600 dark:text-red-400"><x-count :n="$failed" one="com erro" many="com erro" /></span>@endif
            </span>
            @if ($lastTurnAt)
                <span class="shrink-0" title="{{ $lastTurnAt->format('d/m/Y H:i') }}">{{ $lastTurnAt->diffForHumans(short: true) }}</span>
            @endif
        </span>
    </button>
</li>
