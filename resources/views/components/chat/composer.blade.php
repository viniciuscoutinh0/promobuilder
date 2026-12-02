{{-- The request field of the new project screen and of the chat: "+" menu, Planejar pill
     and a round send button, which turns into Parar (wire `stop`) while the agent works (`busy`).
     The text stays editable meanwhile: disabling the Flux composer would disable Parar too.
     Binds the Livewire `prompt` and `planMode` properties. Extra attributes land on the composer. --}}
@props([
    'placeholder',
    'sendLabel' => 'Enviar',
    'busy' => false,
    'planDisabled' => false,
    'rows' => 2,
    'menu' => null,
    'attachable' => false,
    'sendDisabled' => false,
])

{{-- Attachable: the + menu picks files and Ctrl+V pastes images; both upload to `pendingUploads`,
     and files above the size limit are refused in the browser (resources/js/uploads.js). --}}
<div @if ($attachable) x-data="uploadGuard({{ config('promobuilder.files.max_file_kb') * 1024 }})"
    x-on:change.capture="guard($event)" x-on:paste="paste($event, 'pendingUploads')" @endif>
@if ($attachable)
    <input type="file" multiple class="hidden" x-ref="attach" wire:model="pendingUploads"
        accept="{{ collect(\App\Enums\FileKind::extensions())->map(fn ($extension) => '.'.$extension)->implode(',') }}" />
@endif
<flux:composer wire:model="prompt" :rows="$rows" max-rows="10" submit="enter" :placeholder="$placeholder" {{ $attributes }}>
    <x-slot name="actionsLeading">
        @if ($attachable || ($menu !== null && $menu->isNotEmpty()))
            <flux:dropdown position="top" align="start">
                <flux:button size="sm" variant="ghost" square class="rounded-full! border border-zinc-200 dark:border-zinc-600" aria-label="Mais ações" :disabled="$busy">
                    <flux:icon.plus variant="mini" class="size-4" />
                </flux:button>
                <flux:menu>
                    @if ($attachable)
                        <flux:menu.item icon="paper-clip" x-on:click="$refs.attach.click()">Anexar arquivo</flux:menu.item>
                    @endif
                    {{ $menu }}
                </flux:menu>
            </flux:dropdown>
        @endif
    </x-slot>

    <x-slot name="actionsTrailing">
        <div class="flex items-center gap-1">
            <flux:button size="sm" variant="ghost" class="rounded-full!" :disabled="$busy || $planDisabled"
                x-on:click="$wire.planMode = ! $wire.planMode"
                x-bind:class="$wire.planMode ? 'bg-accent/15! text-accent-content! hover:bg-accent/20!' : 'font-normal! text-zinc-500! dark:text-zinc-400!'"
                x-bind:aria-pressed="$wire.planMode ? 'true' : 'false'"
                title="O agente faz perguntas e escreve o SPEC.md antes de gerar código." aria-label="Planejar">
                <flux:icon.light-bulb variant="mini" class="size-4" />
                Planejar
            </flux:button>

            @if ($busy)
                <flux:button size="sm" variant="filled" square class="rounded-full!" wire:click="stop" aria-label="Parar" title="Parar a resposta">
                    <flux:icon.stop variant="mini" class="size-4" />
                </flux:button>
            @else
                <flux:button type="submit" size="sm" variant="primary" square class="rounded-full!" :aria-label="$sendLabel" :disabled="$sendDisabled">
                    <flux:icon.arrow-up variant="mini" class="size-4" />
                </flux:button>
            @endif
        </div>
    </x-slot>
</flux:composer>
</div>
