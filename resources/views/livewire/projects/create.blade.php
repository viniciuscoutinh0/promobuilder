<div class="relative flex min-h-dvh flex-col items-center justify-center overflow-hidden px-4 py-16">
    {{-- Identity band: a soft accent glow behind the request field, in both themes. --}}
    <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(60%_50%_at_50%_100%,var(--color-accent)_0%,transparent_70%)] opacity-15 dark:opacity-25" aria-hidden="true"></div>

    <div class="relative w-full max-w-2xl space-y-6">
        <flux:heading size="xl" level="1" class="text-center text-3xl! font-semibold!">Vamos criar algo, {{ $this->firstName }}</flux:heading>

        @if ($this->canCreate)
            <flux:radio.group wire:model.live="kind" variant="segmented" aria-label="O que criar" class="mx-auto w-fit">
                @foreach ($kinds as $option)
                    <flux:radio :value="$option->value" :label="$option->label()" :icon="$option->icon()" />
                @endforeach
            </flux:radio.group>

            <form wire:submit="create">
                @if ($attachments !== [])
                    <div class="mb-2 flex flex-wrap gap-1.5" data-attachments>
                        @foreach ($attachments as $index => $upload)
                            <flux:badge size="sm" color="zinc" icon="paper-clip" icon:variant="micro" wire:key="pending-{{ $index }}-{{ $upload->getFilename() }}">
                                <span class="max-w-40 truncate">{{ $upload->getClientOriginalName() }}</span>
                                <flux:badge.close wire:click="detach({{ $index }})" aria-label="Tirar {{ $upload->getClientOriginalName() }}" />
                            </flux:badge>
                        @endforeach
                    </div>
                    <x-files.privacy-notice class="mb-2" />
                @endif
                <flux:error name="pendingUploads.*" class="mb-2" />
                <x-chat.skill-tags :skills="$this->taggedSkills" />
                <x-chat.data-tags :sources="$this->taggedDataSources" />
                @if ($this->sourceApp && $kind === App\Enums\ProjectKind::Deck->value)
                    <div class="mb-2 flex flex-wrap gap-1.5" data-source-app>
                        <flux:badge size="sm" color="green" :icon="App\Enums\ProjectKind::App->icon()" icon:variant="micro">
                            <span class="max-w-60 truncate" title="Lê as tabelas e consultas publicadas do app, com o acesso de quem vê a apresentação">Dados do app {{ $this->sourceApp->name }}</span>
                            <flux:badge.close wire:click="forgetSourceApp" aria-label="Não usar os dados de {{ $this->sourceApp->name }}" />
                        </flux:badge>
                    </div>
                @endif
                <x-chat.composer attachable :skills="$this->skillPicker" :tagged-skill-ids="$skillIds" class="shadow-lg" :placeholder="$placeholder" :rows="3" send-label="Criar projeto">
                    <x-slot name="menu">
                        <x-chat.data-submenu :options="$this->companyData" :pending="$dataSourceKeys" />
                        <flux:menu.group heading="Começar de um exemplo">
                            @foreach ($suggestions as $suggestion)
                                <flux:menu.item :icon="$suggestion['icon']" wire:click="$set('prompt', {{ \Illuminate\Support\Js::from($suggestion['prompt']) }})">{{ $suggestion['label'] }}</flux:menu.item>
                            @endforeach
                        </flux:menu.group>
                    </x-slot>
                </x-chat.composer>
                <flux:error name="prompt" class="mt-2" />
            </form>

            {{-- Only while the field is empty: a suggestion must not overwrite what the person typed. --}}
            <div class="flex flex-wrap justify-center gap-2" x-show="! $wire.prompt">
                @foreach ($suggestions as $suggestion)
                    <flux:button size="sm" variant="filled" :icon="$suggestion['icon']" class="rounded-full!"
                        wire:click="$set('prompt', {{ \Illuminate\Support\Js::from($suggestion['prompt']) }})">
                        {{ $suggestion['label'] }}
                    </flux:button>
                @endforeach
            </div>
        @else
            <flux:callout icon="lock-closed" class="mx-auto max-w-lg">
                <flux:callout.text>Você ainda não cria projetos. Peça ao administrador do Builder, ou abra os <flux:link :href="route('projects.index')" wire:navigate>projetos compartilhados com você</flux:link>.</flux:callout.text>
            </flux:callout>
        @endif
    </div>
    <livewire:projects.data-request />
</div>
