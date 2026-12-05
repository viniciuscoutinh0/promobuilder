{{-- The skill picker of the composer (ADR 0008), a Flux command list: opens above the field from the + menu
     (`skill-picker-open`) or when the request starts with "/", which moves the typing into its search.
     Picking calls `tagSkill`. Platform skills are listed read-only: the agent loads them by itself.
     The hovered or keyboard-active option fills the preview beside it. --}}
@props(['catalog', 'platform'])

<div class="relative" x-data="{
        open: false,
        viaSlash: false,
        preview: null,
        show(query = '', viaSlash = false) {
            this.viaSlash = viaSlash;
            this.open = true;
            this.$nextTick(() => {
                const search = this.$refs.picker.querySelector('[data-flux-command-input] input');
                search.value = query;
                search.dispatchEvent(new Event('input', { bubbles: true }));
                search.focus();
                this.syncPreview();
            });
        },
        close(refocus = true) {
            this.open = false;
            this.viaSlash = false;
            this.preview = null;
            if (refocus) this.composerField()?.focus();
        },
        pick(id) {
            if (this.viaSlash) this.clearSlash();
            this.$wire.tagSkill(id);
            this.close();
        },
        syncPreview(option = null) {
            option ??= this.$refs.picker.querySelector('[data-flux-command-item][data-active]:not([data-hidden])');
            this.preview = option ? { ...option.dataset } : null;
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
        onInput(event) {
            // The Flux composer stops the textarea's input event and dispatches its own from ui-composer
            // without bubbling: only the capture phase (x-on:input.capture) reaches this wrapper.
            if (! event.target.closest?.('ui-composer')) return;
            const slash = (this.composerField()?.value ?? '').match(/^\/(\S*)$/);
            if (slash && ! this.open) this.show(slash[1], true);
        },
    }"
    x-on:skill-picker-open.window="show()"
    x-on:input.capture="onInput($event)">
    <div x-show="open" x-cloak
        x-transition:enter="motion-safe:transition-[opacity,scale] motion-safe:duration-(--duration-quick) motion-safe:ease-(--ease-smooth-out)" x-transition:enter-start="opacity-0 scale-(--scale-medium)" x-transition:enter-end="opacity-100 scale-100"
        x-transition:leave="motion-safe:transition-[opacity,scale] motion-safe:duration-(--duration-micro) motion-safe:ease-(--ease-smooth-out)" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-(--scale-tiny)"
        x-on:click.outside="close(false)" x-on:keydown.escape.prevent.stop="close()"
        class="absolute bottom-full start-0 z-30 mb-2 flex w-max origin-bottom-left items-end gap-2">
        {{-- Enter picks the active option; preventing it here keeps it from submitting the request form. --}}
        <flux:command x-ref="picker" class="w-72! shrink-0 bg-white shadow-lg dark:bg-zinc-800" aria-label="Habilidades"
            x-on:keydown.enter.prevent=""
            x-on:keydown="$nextTick(() => syncPreview())"
            x-on:input="$nextTick(() => syncPreview())"
            x-on:mouseover="syncPreview($event.target.closest('[data-flux-command-item]'))">
            <flux:command.input placeholder="Buscar habilidades…" />
            <flux:command.items class="max-h-72">
                <div class="px-2 pt-2 pb-1 text-xs font-medium text-zinc-500">{{ \App\Enums\SkillOrigin::Catalog->label() }}</div>
                @foreach ($catalog as $skill)
                    <flux:command.item icon="sparkles" icon:variant="mini" wire:key="pick-{{ $skill['id'] }}" x-on:click="pick({{ $skill['id'] }})"
                        :data-title="$skill['title']" :data-description="$skill['description']"
                        :data-meta="\App\Enums\SkillOrigin::Catalog->label().($skill['author'] ? ' · cadastrada por '.$skill['author'] : '')"
                        :data-badge="$skill['active'] ? 'Ativa no projeto' : null">
                        <span class="truncate">{{ $skill['title'] }}</span>
                        @if ($skill['active'])
                            <span class="ms-auto ps-2 text-xs font-normal text-zinc-500">Ativa</span>
                        @endif
                    </flux:command.item>
                @endforeach

                @if ($platform !== [])
                    <div class="px-2 pt-3 pb-1 text-xs font-medium text-zinc-500">{{ \App\Enums\SkillOrigin::Platform->label() }} · automáticas</div>
                    @foreach ($platform as $skill)
                        <flux:command.item icon="cog-6-tooth" icon:variant="mini" disabled class="font-mono text-xs! text-zinc-500!" wire:key="platform-{{ $skill['name'] }}"
                            :data-title="$skill['name']" :data-description="$skill['description']"
                            :data-meta="\App\Enums\SkillOrigin::Platform->label().' · carregada automaticamente quando relevante'">
                            {{ $skill['name'] }}
                        </flux:command.item>
                    @endforeach
                @endif
            </flux:command.items>
        </flux:command>

        <div x-show="preview" class="hidden w-72 shrink-0 rounded-xl border border-zinc-200 bg-white p-4 shadow-lg sm:block dark:border-zinc-700 dark:bg-zinc-800" aria-live="polite">
            <template x-if="preview">
                <div class="space-y-2">
                    <flux:heading x-text="preview.title"></flux:heading>
                    <flux:text size="sm" x-text="preview.meta"></flux:text>
                    <div x-show="preview.badge" x-text="preview.badge" class="text-xs font-medium text-accent-content"></div>
                    <flux:text class="line-clamp-6" x-text="preview.description"></flux:text>
                </div>
            </template>
        </div>
    </div>

    {{ $slot }}
</div>
