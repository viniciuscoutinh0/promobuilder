@props(['message'])

@php
    $entries = $message->activity ?? [];
    $tools = \App\Ai\ActivityLog::tools($entries);
    $modal = 'activity-'.$message->id;
@endphp

@if ($tools !== [])
    <div x-data="{ open: false }" class="text-sm">
        <flux:button size="xs" variant="ghost" class="-ms-2 font-normal! text-zinc-500! dark:text-zinc-400!"
            x-on:click="open = ! open" x-bind:aria-expanded="open ? 'true' : 'false'">
            <flux:icon.ellipsis-horizontal-circle variant="mini" class="size-4" />
            <x-count :n="count($tools)" one="ação executada" many="ações executadas" />
            <flux:icon.chevron-down variant="micro" class="size-4 motion-safe:transition-transform motion-safe:duration-(--duration-fast) motion-safe:ease-(--ease-smooth-out)" x-bind:class="open && 'rotate-180'" />
        </flux:button>

        <ul x-show="open" x-collapse.duration.250ms x-cloak class="ms-2 mt-1 space-y-0.5 border-s border-zinc-200 ps-3 dark:border-zinc-700">
            @foreach ($tools as $tool)
                <li>
                    <flux:button size="xs" variant="ghost" class="max-w-full -ms-2 justify-start! font-normal! text-zinc-600! dark:text-zinc-300! [&>span]:truncate"
                        x-on:click="$flux.modal({{ \Illuminate\Support\Js::from($modal) }}).show()">
                        <flux:icon.wrench variant="mini" @class(['size-4 shrink-0', 'text-red-500 dark:text-red-400' => $tool['ok'] === false]) />
                        <span>{{ $tool['label'] }}</span>
                    </flux:button>
                </li>
            @endforeach
        </ul>

        <flux:modal :name="$modal" class="w-full max-w-lg">
            <flux:heading size="lg">Detalhes</flux:heading>
            <div class="mt-4 max-h-[70dvh] space-y-3 overflow-y-auto overscroll-contain pe-1">
                @foreach ($entries as $entry)
                    @if ($entry['type'] === \App\Enums\ActivityEntryType::Tool->value)
                        <div class="flex items-start gap-2 text-sm text-zinc-600 dark:text-zinc-300">
                            <flux:icon.wrench variant="mini" @class(['mt-0.5 size-4 shrink-0', 'text-red-500 dark:text-red-400' => $entry['ok'] === false]) />
                            <span class="min-w-0 wrap-anywhere">{{ $entry['label'] }} <code class="text-xs text-zinc-400 dark:text-zinc-500">{{ $entry['name'] }}</code></span>
                            @if ($entry['ok'] === false)
                                <flux:badge size="sm" color="red" class="shrink-0">falhou</flux:badge>
                            @endif
                        </div>
                    @elseif ($entry['type'] === \App\Enums\ActivityEntryType::Thought->value)
                        <div class="flex gap-2 text-zinc-500 dark:text-zinc-400">
                            <flux:icon.light-bulb variant="mini" class="mt-0.5 size-4 shrink-0" />
                            <x-chat.markdown :text="$entry['text']" class="text-zinc-500! italic dark:text-zinc-400!" />
                        </div>
                    @elseif ($entry['type'] === \App\Enums\ActivityEntryType::Text->value)
                        <x-chat.markdown :text="$entry['text']" />
                    @endif
                @endforeach
            </div>
        </flux:modal>
    </div>
@endif
