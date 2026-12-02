<div class="mx-auto max-w-6xl space-y-6 p-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">Usuários</flux:heading>
            <flux:text>Quem entrou pelo Entra ID. Defina quem cria projetos, a cota diária de IA e os grupos.</flux:text>
        </div>
        <flux:input wire:model.live.debounce.300ms="filters.search" icon="magnifying-glass" placeholder="Buscar por nome ou e-mail" clearable aria-label="Buscar usuários" class="w-full sm:w-72" />
    </div>

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading>{{ $listHeading }}</flux:card.heading>
            <flux:card.subheading>{{ $this->users->total() }} {{ $this->users->total() === 1 ? 'usuário' : 'usuários' }}</flux:card.subheading>
        </flux:card.header>
        <flux:card.body>
            <flux:table bleed :paginate="$this->users">
                <flux:table.columns>
                    <flux:table.column>Nome</flux:table.column>
                    <flux:table.column>Acesso</flux:table.column>
                    <flux:table.column>Grupos</flux:table.column>
                    <flux:table.column align="end">Tokens hoje</flux:table.column>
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
                            <flux:table.cell align="end" class="tabular-nums">
                                {{ number_format((int) $user->tokens_today, 0, ',', '.') }}
                                <span class="text-zinc-400">/ {{ $user->daily_token_limit !== null ? number_format($user->daily_token_limit, 0, ',', '.') : 'padrão' }}</span>
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Ações de {{ $user->name }}" />
                                    <flux:menu>
                                        <flux:menu.item icon="pencil-square" x-on:click="$dispatch('users::edit', { id: {{ $user->id }} })">Editar</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="5" class="text-center text-zinc-500">Nenhum usuário encontrado.</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card.body>
    </flux:card>

    <livewire:admin.users.edit />
</div>
