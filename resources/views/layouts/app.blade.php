<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<x-partials.head :title="$title ?? null" />

<x-partials.body class="flex h-screen flex-col">
    @auth
        <flux:header class="border-b border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <flux:brand :href="route('projects.index')" name="PromoBuilder" wire:navigate />

            <flux:navbar class="ms-4">
                <flux:navbar.item icon:variant="mini" icon="squares-2x2" :href="route('projects.index')" :current="request()->routeIs('projects.*')" wire:navigate>
                    Projetos
                </flux:navbar.item>
                @can('admin')
                    <flux:navbar.item icon:variant="mini" icon="users" :href="route('admin.users.index')" :current="request()->routeIs('admin.users.*')" wire:navigate>
                        Usuários
                    </flux:navbar.item>
                    <flux:navbar.item icon:variant="mini" icon="user-group" :href="route('admin.groups')" :current="request()->routeIs('admin.groups')" wire:navigate>
                        Grupos
                    </flux:navbar.item>
                    <flux:navbar.item icon:variant="mini" icon="hand-thumb-down" :href="route('admin.feedback')" :current="request()->routeIs('admin.feedback')" wire:navigate>
                        Feedback
                    </flux:navbar.item>
                    <flux:dropdown>
                        <flux:navbar.item icon:variant="mini" icon="circle-stack" icon:trailing="chevron-down" :current="request()->routeIs('admin.connections', 'admin.datasets', 'admin.queries', 'admin.grants')"
                            :badge="$pendingGrants > 0 ? $pendingGrants : null" :data-pending-grants="$pendingGrants > 0 ? $pendingGrants : null"
                            :aria-label="$pendingGrants > 0 ? 'Dados, '.$pendingGrants.' pedidos de acesso aguardando' : null">
                            Dados
                        </flux:navbar.item>
                        <flux:navmenu>
                            <flux:navmenu.item icon="server-stack" :href="route('admin.connections')" wire:navigate>Conexões</flux:navmenu.item>
                            <flux:navmenu.item icon="table-cells" :href="route('admin.datasets')" wire:navigate>Datasets</flux:navmenu.item>
                            <flux:navmenu.item icon="code-bracket" :href="route('admin.queries')" wire:navigate>Queries</flux:navmenu.item>
                            <flux:navmenu.item icon="key" :href="route('admin.grants')" wire:navigate>
                                Acessos
                                @if ($pendingGrants > 0)
                                    <flux:badge size="sm" class="ms-auto">{{ $pendingGrants }}</flux:badge>
                                @endif
                            </flux:navmenu.item>
                        </flux:navmenu>
                    </flux:dropdown>
                @endcan
            </flux:navbar>

            <flux:spacer />

            <flux:dropdown position="bottom" align="end">
                <flux:profile :name="auth()->user()->name" :initials="str(auth()->user()->name)->explode(' ')->map(fn ($part) => mb_substr($part, 0, 1))->take(2)->implode('')" />

                <flux:menu>
                    <flux:menu.item disabled>{{ auth()->user()->email }}</flux:menu.item>
                    <flux:menu.separator />
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <flux:menu.item type="submit" icon="arrow-right-start-on-rectangle">Sair</flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>
    @endauth

    <main class="min-h-0 flex-1">
        {{ $slot }}
    </main>

    @persist('toast')
        <flux:toast />
    @endpersist
</x-partials.body>

</html>
