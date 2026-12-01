<div class="relative flex min-h-dvh flex-col items-center justify-center overflow-hidden px-4 py-16">
    {{-- Identity band: a soft accent glow behind the request field, in both themes. --}}
    <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(60%_50%_at_50%_100%,var(--color-accent)_0%,transparent_70%)] opacity-15 dark:opacity-25" aria-hidden="true"></div>

    <div class="relative w-full max-w-2xl space-y-6">
        <flux:heading size="xl" level="1" class="text-center text-3xl! font-semibold!">Vamos criar algo, {{ $this->firstName }}</flux:heading>

        @if ($this->canCreate)
            <form wire:submit="create">
                <flux:composer wire:model="prompt" rows="3" max-rows="10" submit="enter" class="shadow-lg"
                    placeholder="Descreva o app que você quer construir…" label="O que vamos construir?" label:sr-only>
                    <x-slot name="actionsLeading">
                        <flux:field variant="inline" class="ml-1">
                            <flux:switch wire:model="planMode" />
                            <flux:label class="text-sm" title="O agente faz perguntas e escreve o SPEC.md antes de gerar código.">Planejar</flux:label>
                        </flux:field>
                    </x-slot>
                    <x-slot name="actionsTrailing">
                        <flux:button type="submit" size="sm" variant="primary" icon="arrow-up" aria-label="Criar projeto" />
                    </x-slot>
                </flux:composer>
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
