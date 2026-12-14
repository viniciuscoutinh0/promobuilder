{{-- The send button turns into Parar (wire `stop`) while the agent works (`busy`). The text stays
     editable meanwhile: disabling the Flux composer would disable Parar too.
     Binds the Livewire `prompt` and `planMode` properties. Extra attributes land on the composer.
     `skills` (the TagsSkills picker data) adds the skill picker: + submenu and "/" at the start; `taggedSkillIds`
     checks the skills already on the request. --}}
@props([
    'placeholder',
    'sendLabel' => 'Enviar',
    'busy' => false,
    'planDisabled' => false,
    'rows' => 2,
    'menu' => null,
    'attachable' => false,
    'sendDisabled' => false,
    'skills' => null,
    'taggedSkillIds' => [],
])

{{-- Attachable: the + menu picks files and Ctrl+V pastes images; both upload to `pendingUploads`
     through the upload guard. --}}
<x-files.upload-guard :enabled="$attachable" paste="pendingUploads">
@if ($skills !== null)
<x-chat.skill-picker :catalog="$skills['catalog']" :platform="$skills['platform']">
@endif
@if ($attachable)
    <input type="file" multiple class="hidden" x-ref="attach" wire:model="pendingUploads"
        accept="{{ \App\Enums\FileKind::acceptAttribute() }}" />
@endif
{{-- Flux resizes the field only on typing, so a prompt the server sets (cleared after sending) replays an input event. --}}
<flux:composer wire:model="prompt" :rows="$rows" max-rows="10" submit="enter" :placeholder="$placeholder"
    x-data x-init="$watch('$wire.prompt', () => $nextTick(() => $el.querySelector('textarea').dispatchEvent(new Event('input'))))" {{ $attributes }}>
    <x-slot name="actionsLeading">
        @if ($attachable || $skills !== null || ($menu !== null && $menu->isNotEmpty()))
            <flux:dropdown position="top" align="start">
                <flux:button size="sm" variant="ghost" square class="rounded-full! border border-zinc-200 dark:border-zinc-600" aria-label="Mais ações" :disabled="$busy">
                    <flux:icon.plus variant="mini" class="size-4" />
                </flux:button>
                <flux:menu>
                    @if ($attachable)
                        <flux:menu.item icon="paper-clip" x-on:click="$refs.attach.click()">Anexar arquivo</flux:menu.item>
                    @endif
                    @if ($skills !== null)
                        <x-chat.skills-submenu :catalog="$skills['catalog']" :tagged="$taggedSkillIds" />
                    @endif
                    {{ $menu }}
                </flux:menu>
            </flux:dropdown>
        @endif
    </x-slot>

    <x-slot name="actionsTrailing">
        <div class="flex items-center gap-1">
            {{-- The tooltip says why Planejar is off during an interview, not only what it does. A disabled button
                 gets no hover events, so the tooltip wraps a div. --}}
            <flux:tooltip :content="$planDisabled ? 'Responda ou cancele a entrevista antes de mudar o modo.' : 'O agente faz perguntas e escreve o SPEC.md antes de gerar código.'">
                <div>
                    <flux:button size="sm" variant="ghost" class="rounded-full!" :disabled="$busy || $planDisabled"
                        x-on:click="$wire.planMode = ! $wire.planMode"
                        x-bind:class="$wire.planMode ? 'bg-accent/15! text-accent-content! hover:bg-accent/20!' : 'font-normal! text-zinc-500! dark:text-zinc-400!'"
                        x-bind:aria-pressed="$wire.planMode ? 'true' : 'false'"
                        aria-label="Planejar">
                        <flux:icon.light-bulb variant="mini" class="size-4" />
                        Planejar
                    </flux:button>
                </div>
            </flux:tooltip>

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
@if ($skills !== null)
</x-chat.skill-picker>
@endif
</x-files.upload-guard>
