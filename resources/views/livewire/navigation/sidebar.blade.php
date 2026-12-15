{{-- display: contents keeps the sidebar, the mobile header and the search modal direct grid items of
     the Flux body layout. --}}
<div class="contents">
    {{-- Compact pages render the sidebar collapsed from the server, so the first paint already has the final
         width; Flux's boot resets it to open and the script below collapses it again before the next paint. --}}
    <flux:sidebar sticky collapsible :persist="$compact ? 'false' : null"
        :data-flux-sidebar-collapsed-desktop="$compact ? '' : null"
        class="max-lg:border-e border-zinc-200 bg-zinc-50 max-lg:pt-[calc(1rem+env(safe-area-inset-top,0px))] max-lg:pb-[calc(1rem+env(safe-area-inset-bottom,0px))] dark:border-zinc-700 dark:bg-zinc-900">
        <flux:sidebar.header>
            <flux:sidebar.brand :href="route('home')" name="Builder" wire:navigate>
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
            @if ($this->assessmentsAvailable)
                <flux:sidebar.item icon:variant="mini" icon="academic-cap" as="button" wire:click="openAssessment">Aprender IA</flux:sidebar.item>
            @endif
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
            {{-- Collapsed, each group is a menu on hover: a heading group would hide them. --}}
            <flux:sidebar.nav>
                <div class="px-3 py-2 text-sm leading-none font-medium text-zinc-400 in-data-flux-sidebar-collapsed-desktop:hidden">Admin</div>
                @foreach ($this->adminMenu as $group)
                    <flux:sidebar.group expandable :heading="$group['heading']" :icon="$group['icon']" icon:variant="mini" :expanded="$group['expanded']" wire:key="admin-{{ $loop->index }}">
                        @foreach ($group['items'] as $item)
                            <flux:sidebar.item :href="$item['href']" :current="$item['current']" :badge="$item['badge']" :aria-label="$item['ariaLabel']" wire:navigate>{{ $item['label'] }}</flux:sidebar.item>
                        @endforeach
                    </flux:sidebar.group>
                @endforeach
            </flux:sidebar.nav>
        @endcan

        <flux:sidebar.spacer />

        @if ($this->showAiCallout)
            <div class="relative mx-1 rounded-lg border border-zinc-200 bg-white p-3 in-data-flux-sidebar-collapsed-desktop:hidden dark:border-zinc-700 dark:bg-zinc-800">
                <flux:button size="xs" variant="subtle" icon="x-mark" class="absolute! end-1 top-1" wire:click="dismissAiCallout" aria-label="Fechar convite" />
                <div class="pe-5 text-sm font-medium text-zinc-800 dark:text-zinc-100">Descubra o seu nível em IA</div>
                <flux:text size="sm" class="mt-1">Uma conversa rápida e vídeos para começar no Builder.</flux:text>
                <flux:button size="sm" class="mt-2" icon="academic-cap" wire:click="openAssessment">Começar</flux:button>
            </div>
        @endif

        @if ($this->assessmentsAvailable)
            {{-- Mounted on the first opening only: a mounted component subscribes to its channel on every page. --}}
            @if ($assessmentMounted)
                <livewire:assessments.show open wire:key="ai-assessment" />
            @endif
        @endif

        <flux:sidebar.nav>
            <livewire:nakanos.balance />
        </flux:sidebar.nav>

        <flux:dropdown position="top" align="start">
            <flux:sidebar.profile circle :name="auth()->user()->name" :initials="auth()->user()->initials" />

            <flux:menu>
                <flux:menu.item disabled>{{ auth()->user()->email }}</flux:menu.item>
                <flux:menu.separator />
                {{-- Flux keeps the choice in localStorage; @fluxAppearance applies it before the first paint. --}}
                <div class="px-2 py-1.5">
                    <flux:text size="sm" class="mb-1.5">Tema</flux:text>
                    <flux:radio.group x-data variant="segmented" size="sm" x-model="$flux.appearance" aria-label="Tema">
                        <flux:radio value="light" icon="sun">Claro</flux:radio>
                        <flux:radio value="dark" icon="moon">Escuro</flux:radio>
                        <flux:radio value="system" icon="computer-desktop">Sistema</flux:radio>
                    </flux:radio.group>
                </div>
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
        <flux:brand :href="route('home')" name="Builder" wire:navigate>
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
