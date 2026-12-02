{{-- The request field of the new project screen and of the chat: "+" menu, Planejar pill,
     dictation and a round send button. Binds the Livewire `prompt` and `planMode` properties.
     Extra attributes (class, data-*) land on the Flux composer. --}}
@props([
    'placeholder',
    'sendLabel' => 'Enviar',
    'disabled' => false,
    'planDisabled' => false,
    'rows' => 2,
    'menu' => null,
])

<flux:composer wire:model="prompt" :rows="$rows" max-rows="10" submit="enter" :placeholder="$placeholder" :disabled="$disabled" {{ $attributes }}>
    <x-slot name="actionsLeading">
        @if ($menu !== null && $menu->isNotEmpty())
            <flux:dropdown position="top" align="start">
                <flux:button size="sm" variant="ghost" square class="rounded-full! border border-zinc-200 dark:border-zinc-600" aria-label="Mais ações" :disabled="$disabled">
                    <flux:icon.plus variant="mini" class="size-4" />
                </flux:button>
                <flux:menu>{{ $menu }}</flux:menu>
            </flux:dropdown>
        @endif
    </x-slot>

    <x-slot name="actionsTrailing">
        <div class="flex items-center gap-1">
            <flux:button size="sm" variant="ghost" class="rounded-full!" :disabled="$disabled || $planDisabled"
                x-on:click="$wire.planMode = ! $wire.planMode"
                x-bind:class="$wire.planMode ? 'bg-accent/15! text-accent-content! hover:bg-accent/20!' : 'font-normal! text-zinc-500! dark:text-zinc-400!'"
                x-bind:aria-pressed="$wire.planMode ? 'true' : 'false'"
                title="O agente faz perguntas e escreve o SPEC.md antes de gerar código." aria-label="Planejar">
                <flux:icon.light-bulb variant="mini" class="size-4" />
                Planejar
            </flux:button>

            <span x-data="dictation" x-show="supported" x-cloak>
                <flux:button size="sm" variant="ghost" square :disabled="$disabled" x-on:click="toggle()"
                    x-bind:aria-pressed="listening ? 'true' : 'false'" x-bind:class="listening ? 'text-accent-content! animate-pulse' : 'text-zinc-500! dark:text-zinc-400!'"
                    aria-label="Ditar pedido" title="Ditar por voz">
                    <flux:icon.microphone variant="mini" class="size-4" />
                </flux:button>
            </span>

            <flux:button type="submit" size="sm" variant="primary" square class="rounded-full!" :disabled="$disabled" :aria-label="$sendLabel">
                <flux:icon.arrow-up variant="mini" class="size-4" />
            </flux:button>
        </div>
    </x-slot>
</flux:composer>
