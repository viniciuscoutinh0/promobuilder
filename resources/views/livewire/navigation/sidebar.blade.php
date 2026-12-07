{{-- display: contents keeps the sidebar, the mobile header and the search modal direct grid items of
     the Flux body layout. --}}
<div class="contents">
    {{-- Compact pages render the sidebar collapsed from the server, so the first paint already has the final
         width; Flux's boot resets it to open and the script below collapses it again before the next paint. --}}
    <flux:sidebar sticky collapsible :persist="$compact ? 'false' : null"
        :data-flux-sidebar-collapsed-desktop="$compact ? '' : null"
        class="border-e border-zinc-200 bg-zinc-50 max-lg:pt-[calc(1rem+env(safe-area-inset-top,0px))] max-lg:pb-[calc(1rem+env(safe-area-inset-bottom,0px))] dark:border-zinc-700 dark:bg-zinc-900">
        <flux:sidebar.header>
            <flux:sidebar.brand :href="route('home')" name="PromoBuilder" wire:navigate>
                <x-slot name="logo">
                    <x-brand-mark />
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

        @if ($this->projects->isNotEmpty())
            <flux:sidebar.group heading="Recentes" class="in-data-flux-sidebar-collapsed-desktop:hidden">
                @foreach ($this->projects->take(5) as $recent)
                    <flux:sidebar.item :href="route('projects.show', $recent)" :title="$recent->name" :current="request()->route('project')?->is($recent)" wire:navigate>
                        {{ $recent->name }}
                    </flux:sidebar.item>
                @endforeach
            </flux:sidebar.group>
        @endif

        @can('admin')
            <flux:sidebar.group heading="Admin" class="in-data-flux-sidebar-collapsed-desktop:mt-0">
                <flux:sidebar.item icon:variant="mini" icon="users" :href="route('admin.users.index')" :current="request()->routeIs('admin.users.*')" wire:navigate>Usuários</flux:sidebar.item>
                <flux:sidebar.item icon:variant="mini" icon="user-group" :href="route('admin.groups')" :current="request()->routeIs('admin.groups')" wire:navigate>Grupos</flux:sidebar.item>
                <flux:sidebar.item icon:variant="mini" icon="chart-bar" :href="route('admin.chats.index')" :current="request()->routeIs('admin.chats.*')" wire:navigate>Análise dos chats</flux:sidebar.item>
                <flux:sidebar.item icon:variant="mini" icon="hand-thumb-down" :href="route('admin.feedback')" :current="request()->routeIs('admin.feedback')" wire:navigate>Feedback</flux:sidebar.item>
                <flux:sidebar.item icon:variant="mini" icon="sparkles" :href="route('admin.skills')" :current="request()->routeIs('admin.skills')" wire:navigate>Habilidades</flux:sidebar.item>
                <flux:sidebar.item icon:variant="mini" icon="cpu-chip" :href="route('admin.models')" :current="request()->routeIs('admin.models')" wire:navigate>Modelos de IA</flux:sidebar.item>
                <flux:sidebar.item icon:variant="mini" icon="server-stack" :href="route('admin.connections')" :current="request()->routeIs('admin.connections')" wire:navigate>Conexões</flux:sidebar.item>
                <flux:sidebar.item icon:variant="mini" icon="table-cells" :href="route('admin.datasets')" :current="request()->routeIs('admin.datasets')" wire:navigate>Datasets</flux:sidebar.item>
                <flux:sidebar.item icon:variant="mini" icon="code-bracket" :href="route('admin.queries')" :current="request()->routeIs('admin.queries')" wire:navigate>Queries</flux:sidebar.item>
                <flux:sidebar.item icon:variant="mini" icon="key" :href="route('admin.grants')" :current="request()->routeIs('admin.grants')" wire:navigate
                    :badge="$this->pendingGrants > 0 ? $this->pendingGrants : null"
                    :aria-label="$this->pendingGrants > 0 ? 'Acessos, '.$this->pendingGrants.' pedidos aguardando' : null">
                    Acessos
                </flux:sidebar.item>
            </flux:sidebar.group>
        @endcan

        <flux:sidebar.spacer />

        <flux:dropdown position="top" align="start">
            <flux:sidebar.profile :name="auth()->user()->name" :initials="auth()->user()->initials" />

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

    @if ($compact)
        {{-- The project page needs the room: the sidebar stays collapsed, for this page only. Flux's boot opens
             it (persist off), so collapse it in the mutation microtask right after boot, before the next paint;
             a later Alpine x-init would let the open sidebar paint and shift the page twice. --}}
        <script>
            (() => {
                const sidebar = document.querySelector('ui-sidebar');
                const collapse = () => sidebar?.observable ? (sidebar.observable.notify('desktopCollapsed'), true) : false;
                if (sidebar && ! collapse()) {
                    const observer = new MutationObserver(() => collapse() && observer.disconnect());
                    observer.observe(sidebar, { attributes: true });
                }
            })();
        </script>
    @endif

    <flux:header class="border-b border-zinc-200 bg-white min-h-[calc(3.5rem+env(safe-area-inset-top,0px))]! pt-[env(safe-area-inset-top,0px)] lg:hidden dark:border-zinc-700 dark:bg-zinc-900">
        <flux:sidebar.toggle icon="bars-2" inset="left" aria-label="Abrir menu" />
        <flux:spacer />
        <flux:brand :href="route('home')" name="PromoBuilder" wire:navigate>
            <x-slot name="logo">
                <x-brand-mark />
            </x-slot>
        </flux:brand>
    </flux:header>

    <flux:modal name="search-projects" class="w-full max-w-lg p-0!" variant="bare">
        <flux:command>
            <flux:command.input placeholder="Buscar projetos…" />
            <flux:command.items class="max-h-96">
                @foreach ($this->projects as $found)
                    <flux:command.item icon="folder" icon:variant="mini" data-href="{{ route('projects.show', $found) }}" x-on:click="Livewire.navigate($el.dataset.href)">
                        {{ $found->name }}
                    </flux:command.item>
                @endforeach
                <flux:command.empty>Nenhum projeto encontrado.</flux:command.empty>
            </flux:command.items>
        </flux:command>
    </flux:modal>
</div>
