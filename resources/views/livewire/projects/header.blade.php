<div class="shrink-0">
    <div class="flex h-14 shrink-0 items-center justify-between gap-2 px-3">
        <flux:dropdown position="bottom" align="start" class="min-w-0">
            <flux:button variant="ghost" size="sm" icon:trailing="chevron-down" class="max-w-full min-w-0 justify-start! font-semibold! [&>span]:min-w-0 [&>span]:truncate" aria-label="Menu do projeto">
                <span class="min-w-0 truncate" title="{{ $project->name }}">{{ $project->name }}</span>
            </flux:button>
            <flux:menu>
                <flux:menu.item icon="arrow-left" :href="route('projects.index')" wire:navigate>Projetos</flux:menu.item>
                <flux:menu.separator />
                @if ($this->canEdit)
                    <flux:modal.trigger name="project-rename">
                        <flux:menu.item icon="pencil">Renomear</flux:menu.item>
                    </flux:modal.trigger>
                @endif
                <flux:menu.item icon="circle-stack" x-on:click="$dispatch('project-section', { section: '{{ App\Enums\ProjectSection::CompanyData->value }}' })">{{ App\Livewire\Projects\DataAccess::TITLE }}</flux:menu.item>
                @can('delete', $project)
                    <flux:menu.separator />
                    <x-projects.delete-item :project="$project" wire:click="delete" />
                @endcan
            </flux:menu>
        </flux:dropdown>

        <div class="flex shrink-0 items-center gap-1">
        <livewire:projects.members :project="$project" />
        <flux:dropdown position="bottom" align="end">
            <flux:tooltip content="Versões">
                <flux:button size="sm" variant="ghost" icon="clock" aria-label="Versões" />
            </flux:tooltip>

            <flux:menu class="max-h-96 w-md max-w-[calc(100vw-1rem)] overflow-y-auto overscroll-contain">
                @foreach ($this->versions as $version)
                    <flux:menu.item wire:key="version-{{ $version->id }}"
                        :disabled="! $this->canEdit || $version->id === $project->current_version_id"
                        wire:click="restore({{ $version->id }})"
                        wire:confirm="Restaurar a versão {{ $version->number }}? O código atual continua no histórico.">
                        <div class="flex w-full items-center justify-between gap-3">
                            <span class="truncate" title="{{ $version->summary ?? $version->source->label() }}">v{{ $version->number }} · {{ $version->summary ?? $version->source->label() }}</span>
                            <span class="flex shrink-0 gap-1">
                                @if ($version->id === $project->current_version_id)
                                    <flux:badge size="sm" color="zinc" icon="check" icon:variant="micro">Atual</flux:badge>
                                @endif
                                <flux:badge size="sm" :color="$version->build_status->color()">{{ $version->build_status->label() }}</flux:badge>
                            </span>
                        </div>
                    </flux:menu.item>
                @endforeach
            </flux:menu>
        </flux:dropdown>
        </div>
    </div>

@if ($this->canEdit)
    <flux:modal name="project-rename" class="w-full max-w-md">
        <form wire:submit="rename" class="space-y-5">
            <div>
                <flux:heading size="lg">Renomear projeto</flux:heading>
                <flux:text class="mt-1">O endereço do projeto não muda.</flux:text>
            </div>
            <flux:input wire:model="newName" label="Nome" maxlength="80" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Salvar</flux:button>
            </div>
        </form>
    </flux:modal>
@endif
</div>
