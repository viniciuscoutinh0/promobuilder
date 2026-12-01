<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<x-partials.head :title="$title ?? null" />

{{-- Sidebar layout (docs/design.md, "Layout inspirado no Lovable"). Pages own their padding; the
     project page asks for a compact sidebar, collapsed without touching the saved preference. --}}
<x-partials.body>
    @auth
        <flux:sidebar sticky collapsible :persist="($compactSidebar ?? false) ? 'false' : null"
            class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <flux:sidebar.brand :href="route('home')" name="PromoBuilder" wire:navigate>
                    <x-slot name="logo">
                        <span class="flex size-6 items-center justify-center rounded-md bg-accent text-accent-foreground">
                            <flux:icon.sparkles variant="micro" />
                        </span>
                    </x-slot>
                </flux:sidebar.brand>
                <flux:sidebar.collapse tooltip="Recolher menu" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                @can('create', \App\Models\Project::class)
                    <flux:sidebar.item icon:variant="mini" icon="pencil-square" :href="route('projects.create')" :current="request()->routeIs('projects.create')" wire:navigate>
                        Novo
                    </flux:sidebar.item>
                @endcan
                <flux:modal.trigger name="search-projects" shortcut="ctrl.k">
                    <flux:sidebar.item icon:variant="mini" icon="magnifying-glass" as="button" kbd="Ctrl K">Pesquisar</flux:sidebar.item>
                </flux:modal.trigger>
                <flux:sidebar.item icon:variant="mini" icon="squares-2x2" :href="route('projects.index')" :current="request()->routeIs('projects.index')" wire:navigate>
                    Projetos
                </flux:sidebar.item>
            </flux:sidebar.nav>

            @if ($recentProjects->isNotEmpty())
                <flux:sidebar.group heading="Recentes" class="in-data-flux-sidebar-collapsed-desktop:hidden" data-recent-projects>
                    @foreach ($recentProjects as $recent)
                        <flux:sidebar.item :href="route('projects.show', $recent)" :current="request()->route('project')?->is($recent)" wire:navigate>
                            {{ $recent->name }}
                        </flux:sidebar.item>
                    @endforeach
                </flux:sidebar.group>
            @endif

            @can('admin')
                <flux:sidebar.group heading="Admin" class="in-data-flux-sidebar-collapsed-desktop:mt-0" data-admin-navigation>
                    <flux:sidebar.item icon:variant="mini" icon="users" :href="route('admin.users.index')" :current="request()->routeIs('admin.users.*')" wire:navigate>Usuários</flux:sidebar.item>
                    <flux:sidebar.item icon:variant="mini" icon="user-group" :href="route('admin.groups')" :current="request()->routeIs('admin.groups')" wire:navigate>Grupos</flux:sidebar.item>
                    <flux:sidebar.item icon:variant="mini" icon="hand-thumb-down" :href="route('admin.feedback')" :current="request()->routeIs('admin.feedback')" wire:navigate>Feedback</flux:sidebar.item>
                    <flux:sidebar.item icon:variant="mini" icon="server-stack" :href="route('admin.connections')" :current="request()->routeIs('admin.connections')" wire:navigate>Conexões</flux:sidebar.item>
                    <flux:sidebar.item icon:variant="mini" icon="table-cells" :href="route('admin.datasets')" :current="request()->routeIs('admin.datasets')" wire:navigate>Datasets</flux:sidebar.item>
                    <flux:sidebar.item icon:variant="mini" icon="code-bracket" :href="route('admin.queries')" :current="request()->routeIs('admin.queries')" wire:navigate>Queries</flux:sidebar.item>
                    <flux:sidebar.item icon:variant="mini" icon="key" :href="route('admin.grants')" :current="request()->routeIs('admin.grants')" wire:navigate
                        :badge="$pendingGrants > 0 ? $pendingGrants : null" :data-pending-grants="$pendingGrants > 0 ? $pendingGrants : null"
                        :aria-label="$pendingGrants > 0 ? 'Acessos, '.$pendingGrants.' pedidos aguardando' : null">
                        Acessos
                    </flux:sidebar.item>
                </flux:sidebar.group>
            @endcan

            <flux:sidebar.spacer />

            <flux:dropdown position="top" align="start">
                <flux:sidebar.profile :name="auth()->user()->name" :initials="str(auth()->user()->name)->explode(' ')->map(fn ($part) => mb_substr($part, 0, 1))->take(2)->implode('')" />

                <flux:menu>
                    <flux:menu.item disabled>{{ auth()->user()->email }}</flux:menu.item>
                    <flux:menu.separator />
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <flux:menu.item type="submit" icon="arrow-right-start-on-rectangle">Sair</flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:sidebar>

        @if ($compactSidebar ?? false)
            {{-- The project page needs the room: start with the sidebar collapsed, for this page only. --}}
            <div hidden x-init="$nextTick(() => document.querySelector('ui-sidebar')?.observable?.notify('desktopCollapsed'))"></div>
        @endif

        <flux:header class="border-b border-zinc-200 bg-white lg:hidden dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.toggle icon="bars-2" inset="left" aria-label="Abrir menu" />
            <flux:spacer />
            <flux:brand :href="route('home')" name="PromoBuilder" wire:navigate />
        </flux:header>

        <flux:modal name="search-projects" class="w-full max-w-lg p-0!" variant="bare">
            <flux:command>
                <flux:command.input placeholder="Buscar projetos…" />
                <flux:command.items class="max-h-96">
                    @foreach ($searchProjects as $found)
                        <flux:command.item icon="folder" icon:variant="mini" data-href="{{ route('projects.show', $found) }}" x-on:click="Livewire.navigate($el.dataset.href)">
                            {{ $found->name }}
                        </flux:command.item>
                    @endforeach
                    <flux:command.empty>Nenhum projeto encontrado.</flux:command.empty>
                </flux:command.items>
            </flux:command>
        </flux:modal>
    @endauth

    <flux:main class="p-0! {{ ($compactSidebar ?? false) ? 'h-dvh overflow-hidden' : '' }}">
        {{ $slot }}
    </flux:main>

    @persist('toast')
        <flux:toast />
    @endpersist
</x-partials.body>

</html>
