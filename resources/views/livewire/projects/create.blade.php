<div class="relative flex min-h-dvh flex-col items-center justify-center overflow-hidden px-4 py-16">
    {{-- Identity band: a soft accent glow behind the request field, in both themes. --}}
    <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(60%_50%_at_50%_100%,var(--color-accent)_0%,transparent_70%)] opacity-15 dark:opacity-25" aria-hidden="true"></div>

    <div class="relative w-full max-w-2xl space-y-6">
        <flux:heading size="xl" level="1" class="text-center text-3xl! font-semibold!">Vamos criar algo, {{ $this->firstName }}</flux:heading>

        @if ($this->canCreate)
            <form wire:submit="create">
                @if ($attachments !== [])
                    <div class="mb-2 flex flex-wrap gap-1.5" data-attachments>
                        @foreach ($attachments as $index => $upload)
                            <flux:badge size="sm" color="zinc" icon="paper-clip" icon:variant="micro" wire:key="pending-{{ $index }}-{{ $upload->getFilename() }}">
                                <span class="max-w-40 truncate">{{ $upload->getClientOriginalName() }}</span>
                                <flux:badge.close wire:click="detach({{ $index }})" aria-label="Tirar {{ $upload->getClientOriginalName() }}" />
                            </flux:badge>
                        @endforeach
                    </div>
                    <flux:text size="sm" class="mb-2 flex items-center gap-1.5">
                        <flux:icon.shield-exclamation variant="micro" class="shrink-0" />
                        O conteúdo dos anexos vai ao modelo de IA. Não envie dados pessoais de clientes.
                    </flux:text>
                @endif
                <flux:error name="pendingUploads.*" class="mb-2" />
                <x-chat.composer attachable class="shadow-lg" placeholder="Descreva o app que você quer construir…" :rows="3" send-label="Criar projeto">
                    <x-slot name="menu">
                        <flux:menu.group heading="Começar de um exemplo">
                            @foreach ($suggestions as $suggestion)
                                <flux:menu.item :icon="$suggestion['icon']" wire:click="$set('prompt', {{ \Illuminate\Support\Js::from($suggestion['prompt']) }})">{{ $suggestion['label'] }}</flux:menu.item>
                            @endforeach
                        </flux:menu.group>
                    </x-slot>
                </x-chat.composer>
                <flux:error name="prompt" class="mt-2" />
            </form>

            <div class="flex flex-wrap justify-center gap-2">
                @foreach ($suggestions as $suggestion)
                    <flux:button size="sm" variant="filled" :icon="$suggestion['icon']" class="rounded-full!"
                        wire:click="$set('prompt', {{ \Illuminate\Support\Js::from($suggestion['prompt']) }})">
                        {{ $suggestion['label'] }}
                    </flux:button>
                @endforeach
            </div>
        @else
            <flux:callout icon="lock-closed" class="mx-auto max-w-lg">
                <flux:callout.text>Você ainda não cria projetos. Peça ao administrador do PromoBuilder, ou abra os <flux:link :href="route('projects.index')" wire:navigate>projetos compartilhados com você</flux:link>.</flux:callout.text>
            </flux:callout>
        @endif
    </div>
</div>
