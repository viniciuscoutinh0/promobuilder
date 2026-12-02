{{-- What the agent did for an answer: a collapsible "N ações executadas" list of tool calls, and a
     details modal with the whole sequence (thoughts, text and tools), opened from any line. --}}
@props(['message'])

@php
    $entries = $message->activity ?? [];
    $tools = array_values(array_filter($entries, fn (array $entry): bool => $entry['type'] === 'tool'));
    $modal = 'activity-'.$message->id;
@endphp

@if ($tools !== [])
    <div x-data="{ open: false }" class="text-sm">
        <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open ? 'true' : 'false'"
            class="flex items-center gap-1.5 rounded-md py-0.5 text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-100">
            <flux:icon.ellipsis-horizontal-circle variant="mini" class="size-4" />
            {{ count($tools) }} {{ count($tools) === 1 ? 'ação executada' : 'ações executadas' }}
            <flux:icon.chevron-down variant="micro" class="size-4 transition-transform" x-bind:class="open && 'rotate-180'" />
        </button>

        <ul x-show="open" x-collapse x-cloak class="ms-2 mt-1 space-y-0.5 border-s border-zinc-200 ps-3 dark:border-zinc-700">
            @foreach ($tools as $tool)
                <li>
                    <button type="button" x-on:click="$flux.modal(@js($modal)).show()"
                        class="flex max-w-full items-center gap-2 rounded-md py-0.5 text-start text-zinc-600 hover:text-zinc-900 dark:text-zinc-300 dark:hover:text-white">
                        <flux:icon.wrench variant="mini" @class(['size-4 shrink-0', 'text-red-500' => $tool['ok'] === false]) />
                        <span class="truncate">{{ $tool['label'] }}</span>
                    </button>
                </li>
            @endforeach
        </ul>

        <flux:modal :name="$modal" class="w-full max-w-lg">
            <flux:heading size="lg">Detalhes</flux:heading>
            <div class="mt-4 max-h-[70vh] space-y-3 overflow-y-auto pe-1">
                @foreach ($entries as $entry)
                    @if ($entry['type'] === 'tool')
                        <div class="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300">
                            <flux:icon.wrench variant="mini" @class(['size-4 shrink-0', 'text-red-500' => $entry['ok'] === false]) />
                            <span>{{ $entry['label'] }}</span>
                            <code class="text-xs text-zinc-400">{{ $entry['name'] }}</code>
                            @if ($entry['ok'] === false)
                                <flux:badge size="sm" color="red">falhou</flux:badge>
                            @endif
                        </div>
                    @elseif ($entry['type'] === 'thought')
                        <div class="flex gap-2 text-zinc-500 dark:text-zinc-400">
                            <flux:icon.light-bulb variant="mini" class="mt-0.5 size-4 shrink-0" />
                            <x-chat.markdown :text="$entry['text']" class="text-zinc-500! italic dark:text-zinc-400!" />
                        </div>
                    @else
                        <x-chat.markdown :text="$entry['text']" />
                    @endif
                @endforeach
            </div>
        </flux:modal>
    </div>
@endif
