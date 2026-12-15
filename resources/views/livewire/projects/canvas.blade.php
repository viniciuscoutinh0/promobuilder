<section class="hidden min-h-0 flex-col lg:flex"
    x-data="{
        base: @js($previewOrigin),
        origin: @js($previewOrigin),
        tab: 'preview',
        {{-- Mais: its section, and the link that opens it (?tab=mais&section=...). --}}
        section: @js($this->sections[0]->value),
        sections: @js(array_map(fn ($section) => $section->value, $this->sections)),
        init() {
            const query = new URLSearchParams(location.search);
            if (query.get('tab') === 'mais') this.openSection(query.get('section'));
            this.$watch('tab', () => this.syncUrl());
            this.$watch('section', () => this.syncUrl());
        },
        openSection(section) {
            this.section = this.sections.includes(section) ? section : this.sections[0];
            this.tab = 'more';
        },
        syncUrl() {
            const url = new URL(location.href);
            if (this.tab === 'more') {
                url.searchParams.set('tab', 'mais');
                url.searchParams.set('section', this.section);
            } else {
                url.searchParams.delete('tab');
                url.searchParams.delete('section');
            }
            history.replaceState(history.state, '', url);
        },
        path: '/',
        go() {
            this.path = '/' + this.path.trim().replace(/^\/+/, '');
            this.load(this.base + this.path);
        },
        visual: false,
        built: @js($this->hasBuiltPreview),
        {{-- Two frames: a new page loads in the hidden one and crosses over the visible one when ready. --}}
        active: 0,
        frame() { return this.$refs['frame' + this.active]; },
        load(url) {
            const next = 1 - this.active;
            const incoming = this.$refs['frame' + next];
            incoming.onload = () => {
                incoming.onload = null;
                this.active = next;
                this.built = true;
                // After the reveal (--reveal-dur) has finished, with a margin.
                const reveal = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--reveal-dur')) || 400;
                setTimeout(() => { this.$refs['frame' + (1 - next)].src = 'about:blank'; }, reveal + 100);
            };
            incoming.src = url;
        },
        fresh(path) { return this.base + path + (path.includes('?') ? '&' : '?') + 't=' + Date.now(); },
        setVisual(on) {
            this.visual = on;
            this.frame().contentWindow?.postMessage({ type: 'promobuilder:visual-mode', enabled: on }, this.origin);
        },
    }"
    x-on:preview-reload.window="load(fresh(path))"
    x-on:project-section.window="openSection($event.detail.section)"
    x-on:message.window="
        if ($event.origin !== origin || ! [$refs.frame0.contentWindow, $refs.frame1.contentWindow].includes($event.source)) return;
        if ($event.data?.type === 'promobuilder:ready') $event.source.postMessage({ type: 'promobuilder:visual-mode', enabled: visual }, origin);
        if ($event.data?.type === 'promobuilder:element-selected' && visual && $event.source === frame().contentWindow) $wire.$dispatch('visual-element-selected', { src: String($event.data.src), version: Number($event.data.version) || 0 });
    ">
    <div class="flex h-14 shrink-0 items-center gap-2 px-2">
        <div class="flex items-center gap-0.5 rounded-lg bg-zinc-200/70 p-0.5 dark:bg-zinc-800">
            <flux:tooltip content="Preview">
                <flux:button size="sm" square icon="eye" aria-label="Preview" variant="subtle" x-bind:class="tab === 'preview' && 'bg-white! text-zinc-900! shadow-xs dark:bg-zinc-600! dark:text-white!'" x-bind:aria-pressed="tab === 'preview'" x-on:click="tab = 'preview'" />
            </flux:tooltip>
            <flux:tooltip content="Código">
                <flux:button size="sm" square icon="code-bracket" aria-label="Código" variant="subtle" x-bind:class="tab === 'code' && 'bg-white! text-zinc-900! shadow-xs dark:bg-zinc-600! dark:text-white!'" x-bind:aria-pressed="tab === 'code'" x-on:click="tab = 'code'" />
            </flux:tooltip>
            <flux:tooltip content="Arquivos">
                <flux:button size="sm" square icon="paper-clip" aria-label="Arquivos" variant="subtle" x-bind:class="tab === 'files' && 'bg-white! text-zinc-900! shadow-xs dark:bg-zinc-600! dark:text-white!'" x-bind:aria-pressed="tab === 'files'" x-on:click="tab = 'files'" />
            </flux:tooltip>
            <flux:button size="sm" icon="square-3-stack-3d" aria-label="Mais" variant="subtle" x-bind:class="tab === 'more' && 'bg-white! text-zinc-900! shadow-xs dark:bg-zinc-600! dark:text-white!'" x-bind:aria-pressed="tab === 'more'" x-on:click="openSection(section)">Mais</flux:button>
        </div>

        <div class="mx-auto flex min-w-0 max-w-md flex-1 items-center gap-1" x-show="tab === 'preview'">
            @if ($this->canEdit)
                <flux:tooltip content="Editar visualmente">
                    <flux:button size="sm" square icon="cursor-arrow-rays" aria-label="Editar visualmente" variant="ghost" x-bind:class="visual && 'bg-accent! text-accent-foreground!'" x-bind:aria-pressed="visual" x-on:click="setVisual(! visual)" />
                </flux:tooltip>
            @endif
            <form class="min-w-0 flex-1" x-on:submit.prevent="go()">
                <flux:input size="sm" x-model="path" aria-label="Endereço da página" spellcheck="false" class:input="font-mono text-xs">
                    <x-slot name="iconLeading">
                        <flux:button size="xs" variant="subtle" square class="-ms-1" aria-label="Recarregar preview"
                            x-on:click="load(fresh(path))">
                            <flux:icon.arrow-path variant="mini" class="size-4" />
                        </flux:button>
                    </x-slot>
                    <x-slot name="iconTrailing">
                        <flux:button size="xs" variant="subtle" square class="-me-1" aria-label="Abrir em nova aba" x-on:click="window.open(base + path, '_blank', 'noopener')">
                            <flux:icon.arrow-top-right-on-square variant="mini" class="size-4" />
                        </flux:button>
                    </x-slot>
                </flux:input>
            </form>
        </div>

        <div class="ms-auto">
            <livewire:projects.publish :project="$project" />
        </div>
    </div>

    <div class="mx-2 mb-2 flex min-h-0 flex-1 flex-col overflow-hidden rounded-xl panel-edge bg-white dark:bg-zinc-800">
    <div class="relative min-h-0 flex-1" x-show="tab === 'preview'">
        @if ($this->canEdit)
            <livewire:projects.visual-edit :project="$project" />
        @endif
        @if ($this->isBuilding)
            <div class="t-build-bar" role="status" aria-label="Gerando o preview"></div>
        @endif
        <div class="h-full" wire:ignore>
            {{-- Skeleton until the first build; afterwards a new build crosses into view (docs/design.md, "Movimento e ícones"). --}}
            <div @class(['t-skel h-full', 'is-revealed' => $this->hasBuiltPreview]) x-bind:class="{ 'is-revealed': built }">
                <div class="t-skel-skeleton is-pulsing flex flex-col gap-4 bg-white p-6 dark:bg-zinc-800" aria-hidden="true">
                    <div class="h-6 w-1/3 rounded-md bg-zinc-200 dark:bg-zinc-700"></div>
                    <div class="flex flex-1 gap-4">
                        <div class="hidden w-40 rounded-md bg-zinc-100 xl:block dark:bg-zinc-700/60"></div>
                        <div class="flex flex-1 flex-col gap-3">
                            <div class="h-24 rounded-md bg-zinc-100 dark:bg-zinc-700/60"></div>
                            <div class="h-4 w-3/4 rounded-md bg-zinc-100 dark:bg-zinc-700/60"></div>
                            <div class="h-4 w-1/2 rounded-md bg-zinc-100 dark:bg-zinc-700/60"></div>
                            <div class="flex-1 rounded-md bg-zinc-100 dark:bg-zinc-700/60"></div>
                        </div>
                    </div>
                </div>
                <div class="t-skel-content">
                    @foreach ([0, 1] as $index)
                        <iframe x-ref="frame{{ $index }}" @if ($index === 0) src="{{ $previewEntryUrl }}" @endif title="Preview do projeto"
                            @class(['t-preview-frame bg-white', 'is-active' => $index === 0]) x-bind:class="{ 'is-active': active === {{ $index }} }"
                            x-bind:inert="active !== {{ $index }}" x-bind:aria-hidden="active !== {{ $index }} ? 'true' : 'false'"
                            sandbox="allow-scripts allow-same-origin allow-forms allow-popups allow-modals allow-downloads" allow="fullscreen"></iframe>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
    <div class="min-h-0 flex-1" x-show="tab === 'code'" x-cloak>
        <livewire:projects.code :project="$project" lazy />
    </div>
    <div class="min-h-0 flex-1" x-show="tab === 'files'" x-cloak>
        <livewire:projects.files :project="$project" lazy />
    </div>
    <div class="flex min-h-0 flex-1" x-show="tab === 'more'" x-cloak>
        <nav class="w-52 shrink-0 overflow-y-auto border-e border-zinc-200 p-2 dark:border-zinc-700" aria-label="Mais">
            <flux:navlist>
                @foreach ($this->sections as $item)
                    <flux:navlist.item wire:key="section-{{ $item->value }}" :icon="$item->icon()" icon:variant="mini" data-section="{{ $item->value }}"
                        x-bind:data-current="section === '{{ $item->value }}'" x-bind:aria-current="section === '{{ $item->value }}' ? 'page' : null"
                        x-on:click="section = '{{ $item->value }}'">{{ $item->label() }}</flux:navlist.item>
                @endforeach
            </flux:navlist>
        </nav>
        <div class="min-h-0 min-w-0 flex-1">
            @if (in_array(App\Enums\ProjectSection::Analytics, $this->sections, true))
                <div class="h-full" x-show="section === '{{ App\Enums\ProjectSection::Analytics->value }}'" x-cloak>
                    <livewire:projects.analytics :project="$project" lazy />
                </div>
            @endif
            <div class="h-full" x-show="section === '{{ App\Enums\ProjectSection::Skills->value }}'" x-cloak>
                <livewire:projects.skills :project="$project" lazy />
            </div>
            <div class="h-full overflow-y-auto" x-show="section === '{{ App\Enums\ProjectSection::CompanyData->value }}'" x-cloak>
                <livewire:projects.data-access :project="$project" lazy />
            </div>
            @if (in_array(App\Enums\ProjectSection::Emails, $this->sections, true))
                <div class="h-full" x-show="section === '{{ App\Enums\ProjectSection::Emails->value }}'" x-cloak>
                    <livewire:projects.emails :project="$project" lazy />
                </div>
            @endif
            @if (in_array(App\Enums\ProjectSection::Schedules, $this->sections, true))
                <div class="h-full" x-show="section === '{{ App\Enums\ProjectSection::Schedules->value }}'" x-cloak>
                    <livewire:projects.schedules :project="$project" lazy />
                </div>
            @endif
            @if (in_array(App\Enums\ProjectSection::Routines, $this->sections, true))
                <div class="h-full" x-show="section === '{{ App\Enums\ProjectSection::Routines->value }}'" x-cloak>
                    <livewire:projects.routines :project="$project" lazy />
                </div>
            @endif
            @if (in_array(App\Enums\ProjectSection::Roles, $this->sections, true))
                <div class="h-full" x-show="section === '{{ App\Enums\ProjectSection::Roles->value }}'" x-cloak>
                    <livewire:projects.roles :project="$project" lazy />
                </div>
            @endif
            @if ($this->canSeeData)
                <div class="h-full" x-show="section === '{{ App\Enums\ProjectSection::Database->value }}'" x-cloak>
                    <livewire:projects.database :project="$project" lazy />
                </div>
            @endif
        </div>
    </div>
    </div>
</section>
