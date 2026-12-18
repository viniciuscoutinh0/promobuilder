<div class="mx-auto max-w-6xl space-y-6 p-6 lg:p-8">
    {{-- Same header as the other pages (x-admin.page): title and subtitle, the action aligned to their foot. --}}
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Projetos</flux:heading>
            <flux:text>Apps e apresentações que você criou ou que compartilharam com você.</flux:text>
        </div>

        @if ($this->canCreate)
            <flux:button variant="primary" icon="plus" :href="route('projects.create')" wire:navigate>Novo projeto</flux:button>
        @endif
    </div>

    {{-- Search and scope at one size, spread to the grid's edges. --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:input wire:model.live.debounce.300ms="filters.search" icon="magnifying-glass" placeholder="Buscar projetos…" clearable class="w-full sm:w-96" aria-label="Buscar projetos" />
        <flux:radio.group wire:model.live="filters.scope" variant="segmented" aria-label="Quais projetos" class="w-full max-w-full overflow-x-auto sm:w-96">
            @foreach ($scopes as $scope)
                <flux:radio :value="$scope->value" :label="$scope->label()" />
            @endforeach
        </flux:radio.group>
    </div>

    @if ($this->projects->isEmpty())
        @if ($this->filtered)
            <x-empty-state class="py-16" icon="magnifying-glass" heading="Nenhum projeto encontrado" text="Tente outro nome ou mostre todos os projetos.">
                <flux:button size="sm" icon="x-mark" wire:click="clearFilters">Mostrar todos</flux:button>
            </x-empty-state>
        @else
            <x-empty-state class="py-16" icon="squares-2x2" heading="Nenhum projeto ainda"
                :text="$this->canCreate ? 'Descreva o que você quer construir e o agente monta para você.' : 'Peça ao administrador do Builder acesso para criar projetos.'">
                @if ($this->canCreate)
                    <flux:button variant="primary" size="sm" icon="plus" :href="route('projects.create')" wire:navigate>Novo projeto</flux:button>
                @endif
            </x-empty-state>
        @endif
    @else
        <div class="grid grid-cols-1 gap-x-5 gap-y-7 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($this->projects as $project)
                <x-projects.card :project="$project" :photo="$this->photos[$project->id] ?? null" :can-create="$this->canCreate" wire:key="project-{{ $project->id }}" />
            @endforeach
        </div>
    @endif
</div>
