{{-- A planning answer: its summary and, when it wrote one, the spec draft with its state (ADR 0006).
     Editors decide a pending draft: edit it, discard it, or approve it and build the app. --}}
@props(['message', 'kind' => App\Enums\ProjectKind::App, 'actionable' => false])
@php($deck = $kind === App\Enums\ProjectKind::Deck)

<flux:card body="inset" variant="soft" size="sm" class="w-full">
    <flux:card.header>
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-1.5 text-sm font-medium text-zinc-900 dark:text-white">
                <flux:icon.document-text variant="mini" class="size-4 shrink-0" /> {{ $deck ? 'Roteiro da apresentação' : 'Spec do app' }}
            </div>
            @if ($message->spec_state !== null)
                <flux:badge size="sm" :color="$message->spec_state->color()">{{ $message->spec_state->label() }}</flux:badge>
            @endif
        </div>
        <x-chat.markdown :text="$message->content" class="mt-2" />
    </flux:card.header>

    @if ($message->spec_draft !== null)
        <flux:card.body>
            <div x-data="{ open: @js($actionable) }">
                <flux:button size="xs" variant="ghost" class="w-full justify-start! font-normal! text-zinc-500! dark:text-zinc-400!"
                    x-on:click="open = ! open" x-bind:aria-expanded="open ? 'true' : 'false'">
                    <flux:icon.chevron-down variant="micro" class="size-4 motion-safe:transition-transform motion-safe:duration-(--duration-fast) motion-safe:ease-(--ease-smooth-out)" x-bind:class="open && 'rotate-180'" />
                    <span x-text="open ? 'Esconder a spec' : 'Ver a spec'"></span>
                </flux:button>
                <div x-show="open" x-collapse.duration.250ms class="mt-2 max-h-96 overflow-y-auto overscroll-contain">
                    <x-chat.markdown :text="$message->spec_draft" />
                </div>
            </div>

            @if ($actionable)
                <div class="mt-3 flex flex-wrap justify-end gap-2">
                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="discardSpec"
                        wire:confirm="Descartar este rascunho? O projeto continua como está.">Descartar</flux:button>
                    <flux:button size="sm" icon="pencil-square" wire:click="editSpec">Editar</flux:button>
                    <flux:button size="sm" variant="primary" icon="sparkles" wire:click="approveSpec">{{ $deck ? 'Aprovar e gerar apresentação' : 'Aprovar e gerar app' }}</flux:button>
                </div>
            @endif
        </flux:card.body>
    @endif
</flux:card>
