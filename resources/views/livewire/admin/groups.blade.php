<div class="mx-auto max-w-6xl space-y-6 p-6">
    <div class="flex items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">Grupos</flux:heading>
            <flux:text>Libere a criação de projetos para equipes inteiras.</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">Novo grupo</flux:button>
    </div>

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading>Grupos cadastrados</flux:card.heading>
            <flux:card.subheading>{{ $this->groups->count() }} {{ $this->groups->count() === 1 ? 'grupo' : 'grupos' }}</flux:card.subheading>
        </flux:card.header>
        <flux:card.body>
            <flux:table bleed>
                <flux:table.columns>
                    <flux:table.column>Nome</flux:table.column>
                    <flux:table.column>Cria projetos</flux:table.column>
                    <flux:table.column align="end">Membros</flux:table.column>
                    <flux:table.column />
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->groups as $group)
                        <flux:table.row :key="$group->id">
                            <flux:table.cell class="font-medium">{{ $group->name }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:badge size="sm" :color="$group->can_create_projects ? 'green' : 'zinc'">{{ $group->can_create_projects ? 'Sim' : 'Não' }}</flux:badge>
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $group->users_count }}</flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Ações de {{ $group->name }}" />
                                    <flux:menu>
                                        <flux:menu.item icon="pencil-square" wire:click="edit({{ $group->id }})">Editar</flux:menu.item>
                                        <flux:menu.separator />
                                        <flux:menu.item icon="trash" variant="danger" wire:click="delete({{ $group->id }})"
                                            wire:confirm="Remover o grupo {{ $group->name }}? Os usuários continuam existindo.">Remover</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="4" class="text-center text-zinc-500">Nenhum grupo ainda.</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card.body>
    </flux:card>

    <flux:modal name="groups-form" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $form->group ? 'Editar grupo' : 'Novo grupo' }}</flux:heading>

            <flux:input wire:model="form.name" label="Nome" placeholder="Comercial" />
            <flux:switch wire:model="form.can_create_projects" label="Membros podem criar projetos" />

            <flux:pillbox wire:model="form.user_ids" multiple searchable label="Membros" placeholder="Escolha os usuários">
                @foreach ($this->users as $user)
                    <flux:pillbox.option :value="$user->id">{{ $user->name }}</flux:pillbox.option>
                @endforeach
            </flux:pillbox>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Salvar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
