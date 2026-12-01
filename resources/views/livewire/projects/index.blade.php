<div class="mx-auto max-w-6xl space-y-6 p-6">
    <div class="flex items-center justify-between gap-4">
        <div>
            <flux:heading size="xl">Projetos</flux:heading>
            <flux:text>Aplicações que você criou ou que foram compartilhadas com você.</flux:text>
        </div>

        @if ($this->canCreate)
            <flux:modal.trigger name="projects-create">
                <flux:button variant="primary" icon="plus">Novo projeto</flux:button>
            </flux:modal.trigger>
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

    @if ($this->canCreate)
    <flux:modal name="projects-create" class="w-full max-w-lg">
        <form wire:submit="create" class="space-y-6">
            <div>
                <flux:heading size="lg">Novo projeto</flux:heading>
                <flux:text class="mt-1">Dê um nome e conte o que a aplicação deve fazer.</flux:text>
            </div>

            <flux:input wire:model="form.name" label="Nome" placeholder="Controle de estoque das lojas" />

            <flux:textarea wire:model="form.prompt" label="O que vamos construir?" rows="5"
                placeholder="Uma tela com a lista de produtos, filtro por loja e um gráfico de vendas por semana." />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Criar projeto</flux:button>
            </div>
        </form>
    </flux:modal>
    @endif
</div>
