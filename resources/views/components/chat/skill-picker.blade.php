{{-- The skill picker of the composer (ADR 0008): opens above it from the + menu (`skill-picker-open`)
     or when the request starts with "/", which then filters the list. Picking calls `tagSkill`.
     Platform skills are listed read-only: the agent loads them by itself. --}}
@props(['catalog', 'platform'])

{{-- The key changes with the data, so Livewire re-creates the picker instead of keeping stale Alpine state. --}}
<div class="relative" wire:key="skill-picker-{{ md5(json_encode([$catalog, $platform])) }}" x-data="{
        open: false,
        viaSlash: false,
        query: '',
        highlighted: 0,
        hovered: null,
        catalog: @js($catalog),
        platform: @js($platform),
        get matches() {
            const query = this.query.toLowerCase();
            return this.catalog.filter((skill) => (skill.title + ' ' + skill.name + ' ' + skill.description).toLowerCase().includes(query));
        },
        get platformMatches() {
            const query = this.query.toLowerCase();
            return this.platform.filter((skill) => (skill.name + ' ' + skill.description).toLowerCase().includes(query));
        },
        get preview() {
            return this.hovered ?? this.matches[this.highlighted] ?? null;
        },
        show(query = '', viaSlash = false) {
            this.query = query;
            this.viaSlash = viaSlash;
            this.highlighted = 0;
            this.hovered = null;
            this.open = true;
            if (! viaSlash) this.$nextTick(() => this.$refs.search.focus());
        },
        close() {
            this.open = false;
            this.viaSlash = false;
        },
        pick(skill) {
            if (this.viaSlash) this.clearSlash();
            this.$wire.tagSkill(skill.id);
            this.close();
        },
        composerField() {
            return this.$el.querySelector('ui-composer textarea');
        },
        clearSlash() {
            const field = this.composerField();
            if (! field) return;
            // Through the field, so the Flux composer tells wire:model, as when the person types.
            field.value = '';
            field.dispatchEvent(new Event('input'));
        },
        move(step) {
            const count = this.matches.length;
            if (count > 0) this.highlighted = (this.highlighted + step + count) % count;
            this.hovered = null;
        },
        onInput(event) {
            // The Flux composer stops the textarea's input event and dispatches its own from ui-composer
            // without bubbling: only the capture phase (x-on:input.capture) reaches this wrapper.
            if (! event.target.closest?.('ui-composer')) return;
            const slash = (this.composerField()?.value ?? '').match(/^\/(\S*)$/);
            if (slash) this.show(slash[1], true);
            else if (this.viaSlash) this.close();
        },
        onKeydown(event) {
            if (! this.open || ! this.viaSlash) return;
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                this.move(event.key === 'ArrowDown' ? 1 : -1);
            } else if ((event.key === 'Enter' || event.key === 'Tab') && this.matches[this.highlighted]) {
                event.preventDefault();
                event.stopPropagation();
                this.pick(this.matches[this.highlighted]);
            }
        },
    }"
    x-on:skill-picker-open.window="show()"
    x-on:input.capture="onInput($event)"
    x-on:keydown.capture="onKeydown($event)"
    x-on:keydown.escape="open && close()">
    <div x-show="open" x-cloak
        x-transition:enter="motion-safe:transition-opacity motion-safe:duration-(--duration-quick) motion-safe:ease-(--ease-out)" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
        x-transition:leave="motion-safe:transition-opacity motion-safe:duration-(--duration-micro) motion-safe:ease-(--ease-out)" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" x-on:click.outside="close()"
        class="absolute bottom-full start-0 z-30 mb-2 flex items-end gap-2">
        <div class="w-72 overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-800" role="dialog" aria-label="Habilidades">
            <div class="flex items-center gap-2 border-b border-zinc-200 px-3 py-2 dark:border-zinc-700">
                <flux:icon.magnifying-glass variant="micro" class="text-zinc-400" />
                <input x-ref="search" x-model="query" type="text" placeholder="Buscar habilidades…" aria-label="Buscar habilidades"
                    class="w-full bg-transparent text-sm text-zinc-800 outline-none placeholder:text-zinc-400 dark:text-white"
                    x-on:input="highlighted = 0; hovered = null"
                    x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)"
                    x-on:keydown.enter.prevent.stop="matches[highlighted] && pick(matches[highlighted])" />
            </div>

            <div class="max-h-72 overflow-y-auto p-1">
                <div class="px-2 pt-2 pb-1 text-xs font-medium text-zinc-500">Da Promofarma</div>
                <template x-for="(skill, index) in matches" :key="skill.id">
                    <button type="button" class="flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-start text-sm text-zinc-800 dark:text-white"
                        x-bind:class="index === highlighted && ! hovered?.platform ? 'bg-zinc-100 dark:bg-zinc-700' : ''"
                        x-on:mouseenter="highlighted = index; hovered = null" x-on:click="pick(skill)">
                        <flux:icon.sparkles variant="micro" class="shrink-0 text-zinc-400" />
                        <span class="min-w-0 flex-1 truncate" x-text="skill.title"></span>
                        <span x-show="skill.active" class="text-xs text-zinc-500">Ativa</span>
                    </button>
                </template>
                <div x-show="matches.length === 0" class="px-2 py-1.5 text-sm text-zinc-500">Nenhuma habilidade encontrada.</div>

                <div x-show="platformMatches.length > 0" class="px-2 pt-3 pb-1 text-xs font-medium text-zinc-500">Da plataforma · automáticas</div>
                <template x-for="skill in platformMatches" :key="skill.name">
                    <div class="flex items-center gap-2 rounded-lg px-2 py-1.5 font-mono text-xs text-zinc-500"
                        x-on:mouseenter="hovered = { ...skill, platform: true }" x-on:mouseleave="hovered = null">
                        <flux:icon.cog-6-tooth variant="micro" class="shrink-0" />
                        <span class="truncate" x-text="skill.name"></span>
                    </div>
                </template>
            </div>
        </div>

        <div x-show="preview" class="hidden w-72 rounded-xl border border-zinc-200 bg-white p-4 shadow-lg sm:block dark:border-zinc-700 dark:bg-zinc-800" aria-live="polite">
            <template x-if="preview">
                <div class="space-y-2">
                    <div class="font-medium text-zinc-800 dark:text-white" x-text="preview.platform ? preview.name : preview.title"></div>
                    <div class="text-xs text-zinc-500"
                        x-text="preview.platform ? 'Da plataforma · carregada automaticamente quando relevante' : 'Da Promofarma' + (preview.author ? ' · cadastrada por ' + preview.author : '')"></div>
                    <div x-show="preview.active" class="text-xs font-medium text-accent-content">Ativa no projeto</div>
                    <p class="line-clamp-6 text-sm text-zinc-600 dark:text-zinc-300" x-text="preview.description"></p>
                </div>
            </template>
        </div>
    </div>

    {{ $slot }}
</div>
