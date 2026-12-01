<div class="mx-auto max-w-6xl space-y-6 p-6">
    <div class="flex items-center justify-between gap-4">
        <div>
            <flux:heading size="xl">Projetos</flux:heading>
            <flux:text>Aplicações que você criou ou que foram compartilhadas com você.</flux:text>
        </div>

        @if ($this->canCreate)
            <flux:button variant="primary" icon="plus" :href="route('projects.create')" wire:navigate>Novo projeto</flux:button>
        @endif
    </div>

    @if ($this->projects->isEmpty())
        <flux:card class="py-12 text-center">
            <flux:heading>Nenhum projeto ainda</flux:heading>
            <flux:text class="mt-2">
                @if ($this->canCreate)
                    Clique em "Novo projeto" e descreva o que você quer construir.
                @else
                    Peça ao administrador do PromoBuilder acesso para criar projetos.
                @endif
            </flux:text>
        </flux:card>
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($this->projects as $project)
                <a href="{{ route('projects.show', $project) }}" wire:navigate wire:key="project-{{ $project->id }}" class="block">
                    <flux:card class="h-full space-y-3 transition hover:border-zinc-400 dark:hover:border-zinc-500">
                        <flux:heading>{{ $project->name }}</flux:heading>
                        <div class="flex items-center justify-between gap-2">
                            <flux:text size="sm">Atualizado {{ $project->updated_at->diffForHumans() }}</flux:text>
                            @if ($project->currentVersion)
                                <flux:badge size="sm" :color="$project->currentVersion->build_status->color()">
                                    v{{ $project->currentVersion->number }}
                                </flux:badge>
                            @endif
                        </div>
                    </flux:card>
                </a>
            @endforeach
        </div>
    @endif

</div>
