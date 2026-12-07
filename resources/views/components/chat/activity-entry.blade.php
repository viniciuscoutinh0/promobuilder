@props(['entry', 'detailed' => false, 'step' => null])

{{-- One entry of what the agent did. Detailed (the admin's analysis) adds the tool arguments, tools
     without a result and the tokens of each model call. --}}
@switch($entry['type'])
    @case(\App\Enums\ActivityEntryType::Thought->value)
        <div class="flex gap-2 text-zinc-500 dark:text-zinc-400">
            <flux:icon.light-bulb variant="mini" class="mt-0.5 size-4 shrink-0" />
            <x-chat.markdown :text="$entry['text']" class="min-w-0 text-zinc-500! italic dark:text-zinc-400!" />
        </div>
        @break
    @case(\App\Enums\ActivityEntryType::Text->value)
        <x-chat.markdown :text="$entry['text']" />
        @break
    @case(\App\Enums\ActivityEntryType::Tool->value)
        @php($arguments = $detailed ? ($entry['arguments'] ?? null) : null)
        <div @if ($arguments !== null) x-data="{ open: false }" @endif class="text-sm text-zinc-600 dark:text-zinc-300">
            @if ($arguments !== null)
                <button type="button" class="flex w-full min-w-0 items-start gap-2 text-start" x-on:click="open = ! open" x-bind:aria-expanded="open ? 'true' : 'false'">
            @else
                <div class="flex min-w-0 items-start gap-2">
            @endif
                <flux:icon.wrench variant="mini" @class(['mt-0.5 size-4 shrink-0', 'text-red-500 dark:text-red-400' => $entry['ok'] === false, 'text-zinc-400' => $entry['ok'] !== false]) />
                <span class="min-w-0 flex-1 wrap-anywhere">{{ $entry['label'] }} <code class="text-xs text-zinc-400 dark:text-zinc-500">{{ $entry['name'] }}</code></span>
                @if ($entry['ok'] === false)
                    <flux:badge size="sm" color="red" class="shrink-0">falhou</flux:badge>
                @elseif ($detailed && $entry['ok'] === null)
                    <flux:badge size="sm" class="shrink-0">sem resultado</flux:badge>
                @endif
                @if ($arguments !== null)
                    <flux:icon.chevron-down variant="micro" class="mt-0.5 size-4 shrink-0 text-zinc-400" x-bind:class="open && 'rotate-180'" />
                @endif
            @if ($arguments !== null)
                </button>
            @else
                </div>
            @endif
            @if ($arguments !== null)
                <pre x-show="open" x-cloak class="mt-2 max-h-72 overflow-auto overscroll-contain rounded-lg bg-zinc-100 p-3 font-mono text-xs whitespace-pre-wrap wrap-anywhere dark:bg-zinc-800">{{ $arguments }}</pre>
            @endif
        </div>
        @break
    @case(\App\Enums\ActivityEntryType::Step->value)
        @if ($detailed)
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md bg-zinc-50 px-2 py-1 text-xs text-zinc-500 dark:bg-zinc-800/60 dark:text-zinc-400">
                <span class="font-medium text-zinc-700 dark:text-zinc-200">Chamada {{ $step }} ao modelo</span>
                <span>input <x-tokens :n="$entry['input']" /></span>
                @if ($entry['cache_read'])
                    <span>cache lido <x-tokens :n="$entry['cache_read']" /></span>
                @endif
                @if ($entry['cache_write'])
                    <span>cache escrito <x-tokens :n="$entry['cache_write']" /></span>
                @endif
                <span>output <x-tokens :n="$entry['output']" /></span>
                @if ($entry['reasoning'])
                    <span>raciocínio <x-tokens :n="$entry['reasoning']" /></span>
                @endif
            </div>
        @endif
        @break
@endswitch
