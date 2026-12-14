<div class="h-full overflow-y-auto p-4">
    <div class="mx-auto max-w-3xl space-y-6">
        <div class="space-y-1">
            <flux:heading size="lg" level="2">Habilidades</flux:heading>
            <flux:text>O agente carrega uma habilidade quando ela combina com o pedido.</flux:text>
        </div>

        <flux:card body="inset" variant="soft">
            <flux:card.header>
                <flux:card.heading>{{ \App\Enums\SkillOrigin::Catalog->label() }} <span class="font-normal text-zinc-500">· {{ $this->active->count() }} de {{ $limit }} ativas</span></flux:card.heading>
                <flux:card.subheading>Ative as que o projeto deve usar. No máximo {{ $limit }}.</flux:card.subheading>
            </flux:card.header>
            <flux:card.body class="p-0">
                <x-tile.grid>
                    @forelse ($this->catalog as $skill)
                        @php($state = $this->states[$skill->id])
                        <x-tile wire:key="skill-{{ $skill->id }}" icon="sparkles" :heading="$skill->title" :text="$skill->description" title="{{ $skill->description }}">
                            @if ($state['restricted'])
                                <x-slot:badges>
                                    <flux:tooltip content="Restrita a grupos de que você não faz parte">
                                        <flux:badge size="sm" color="zinc" icon="lock-closed">Restrita</flux:badge>
                                    </flux:tooltip>
                                </x-slot:badges>
                            @endif
                            @if ($state['full'])
                                <flux:tooltip content="Limite de {{ $limit }} ativas. Desative uma antes.">
                                    <div><flux:switch :checked="false" disabled aria-label="Ativar {{ $skill->title }} no projeto: limite atingido" /></div>
                                </flux:tooltip>
                            @else
                                <flux:switch :checked="$state['active']" :disabled="! $state['toggleable']" wire:click="toggle({{ $skill->id }})"
                                    aria-label="{{ $state['active'] ? 'Desativar' : 'Ativar' }} {{ $skill->title }} no projeto" />
                            @endif
                        </x-tile>
                    @empty
                        <x-empty-state class="@xl:col-span-2" icon="sparkles" heading="Nenhuma habilidade no catálogo" text="Os admins cadastram habilidades em Admin → Habilidades." />
                    @endforelse
                </x-tile.grid>
            </flux:card.body>
        </flux:card>

        <flux:card body="inset" variant="soft">
            <flux:card.header>
                <flux:card.heading>{{ \App\Enums\SkillOrigin::Platform->label() }} <span class="font-normal text-zinc-500">· {{ count($this->platform) }}</span></flux:card.heading>
                <flux:card.subheading>Sempre disponíveis. O agente carrega sozinho quando o pedido precisa.</flux:card.subheading>
            </flux:card.header>
            <flux:card.body class="p-0">
                <x-tile.grid>
                    @foreach ($this->platform as $skill)
                        <x-tile wire:key="platform-{{ $skill->name }}" icon="cpu-chip" mono :heading="$skill->name" :text="$skill->description" title="{{ $skill->description }}" />
                    @endforeach
                </x-tile.grid>
            </flux:card.body>
        </flux:card>
    </div>
</div>
