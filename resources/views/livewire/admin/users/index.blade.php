<x-admin.page title="Usuários" subtitle="Quem entrou pelo Entra ID. Defina quem cria projetos e os grupos, e veja os nakanos de cada um.">
    <x-slot:actions class="w-full sm:w-72">
        <flux:input wire:model.live.debounce.300ms="filters.search" icon="magnifying-glass" placeholder="Buscar por nome ou e-mail" clearable aria-label="Buscar usuários" />
    </x-slot:actions>

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading>{{ $listHeading }}</flux:card.heading>
            <flux:card.subheading><x-count :n="$this->users->total()" one="usuário" many="usuários" /></flux:card.subheading>
        </flux:card.header>
        <flux:card.body>
            <flux:table bleed :paginate="$this->users">
                <flux:table.columns>
                    <flux:table.column>Nome</flux:table.column>
                    <flux:table.column>Acesso</flux:table.column>
                    <flux:table.column>Grupos</flux:table.column>
                    <flux:table.column align="end">Nakanos</flux:table.column>
                    <flux:table.column />
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->users as $user)
                        <flux:table.row :key="$user->id">
                            <flux:table.cell>
                                <div class="font-medium text-zinc-800 dark:text-white">{{ $user->name }}</div>
                                <div class="text-xs text-zinc-500">{{ $user->email }}</div>
                            </flux:table.cell>
                            <flux:table.cell class="space-x-1">
                                @if ($user->is_admin)
                                    <flux:badge size="sm" color="purple">Admin</flux:badge>
                                @endif
                                @if ($user->can_create_projects)
                                    <flux:badge size="sm" color="green">Cria projetos</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>{{ $user->groups->pluck('name')->join(', ') ?: '—' }}</flux:table.cell>
                            <flux:table.cell align="end" @class(['tabular-nums', 'text-red-600 dark:text-red-400' => $user->nakanos <= 0])>
                                {{ \Illuminate\Support\Number::format($user->nakanos, locale: app()->getLocale()) }}
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Ações de {{ $user->name }}" />
                                    <flux:menu>
                                        <flux:menu.item icon="pencil-square" x-on:click="$dispatch('users::edit', { id: {{ $user->id }} })">Editar</flux:menu.item>
                                        <flux:menu.item icon="plus-circle" x-on:click="$dispatch('users::adjust-nakanos', { id: {{ $user->id }} })">Ajustar nakanos</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <x-table-empty colspan="5" icon="users">Nenhum usuário encontrado.</x-table-empty>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card.body>
    </flux:card>

    <livewire:admin.users.edit />
    <livewire:admin.users.adjust-nakanos />
</x-admin.page>
