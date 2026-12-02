{{-- The Habilidades tab (ADR 0008): catalog skills the agent loads when they match the task. --}}
<div class="flex h-full min-h-0 flex-col gap-6 overflow-y-auto p-4">
    <section class="space-y-3">
        <div>
            <flux:heading>Da Promofarma</flux:heading>
            <flux:text size="sm">{{ $this->active->count() }} de {{ $limit }} ativas. O agente carrega uma habilidade ativa quando ela combina com o pedido.</flux:text>
        </div>

        @if ($this->catalog->isEmpty())
            <div class="rounded-lg border border-dashed border-zinc-200 py-8 text-center dark:border-white/10">
                <flux:icon.sparkles variant="solid" class="mx-auto size-8 text-zinc-300 dark:text-zinc-600" />
                <flux:heading class="mt-2">Nenhuma habilidade no catálogo</flux:heading>
                <flux:text class="mt-1">Os admins cadastram habilidades em Admin → Habilidades.</flux:text>
            </div>
        @else
            <flux:item.group>
                @foreach ($this->catalog as $skill)
                    @php($state = $this->states[$skill->id])
                    <flux:item wire:key="skill-{{ $skill->id }}">
                        <flux:item.media>
                            <flux:avatar size="sm" icon="sparkles" />
                        </flux:item.media>
                        <flux:item.heading level="3">{{ $skill->title }}</flux:item.heading>
                        <flux:item.subheading class="line-clamp-2">{{ $skill->description }}</flux:item.subheading>
                        <flux:item.actions>
                            @if ($state['restricted'])
                                <flux:tooltip content="Restrita a grupos de que você não faz parte">
                                    <flux:badge size="sm" color="zinc" icon="lock-closed">Restrita</flux:badge>
                                </flux:tooltip>
                            @endif
                            @if ($state['full'])
                                <flux:tooltip content="Limite de {{ $limit }} ativas. Desative uma antes.">
                                    <div><flux:switch :checked="false" disabled aria-label="Ativar {{ $skill->title }} no projeto: limite atingido" /></div>
                                </flux:tooltip>
                            @else
                                <flux:switch :checked="$state['active']" :disabled="! $state['toggleable']" wire:click="toggle({{ $skill->id }})"
                                    aria-label="{{ $state['active'] ? 'Desativar' : 'Ativar' }} {{ $skill->title }} no projeto" />
                            @endif
                        </flux:item.actions>
                    </flux:item>
                @endforeach
            </flux:item.group>
        @endif
    </section>

    <section class="space-y-3">
        <div>
            <flux:heading>Da plataforma</flux:heading>
            <flux:text size="sm">Sempre disponíveis. O agente carrega sozinho quando o pedido precisa.</flux:text>
        </div>

        <flux:item.group>
            @foreach ($this->platform as $skill)
                <flux:item wire:key="platform-{{ $skill->name }}">
                    <flux:item.heading level="3" class="font-mono">{{ $skill->name }}</flux:item.heading>
                    <flux:item.subheading class="line-clamp-2">{{ $skill->description }}</flux:item.subheading>
                    <flux:item.actions>
                        <flux:text size="sm">Automática</flux:text>
                    </flux:item.actions>
                </flux:item>
            @endforeach
        </flux:item.group>
    </section>
</div>
