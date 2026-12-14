<div class="h-full overflow-y-auto p-4">
    <div class="mx-auto max-w-3xl space-y-6">
        <div class="space-y-1">
            <flux:heading size="lg" level="2">{{ App\Livewire\Projects\DataAccess::TITLE }}</flux:heading>
            <flux:text>Tabelas e relatórios dos sistemas da casa que o app pode ler. A IA só usa os disponíveis neste projeto.</flux:text>
            @unless ($this->canChooseData)
                <flux:text class="mt-1 text-sm">{{ App\Livewire\Projects\DataAccess::ONLY_OWNER }}</flux:text>
            @endunless
        </div>

        @php($groups = [
            'available' => ['Disponível neste projeto', 'O app e a IA já podem usar.'],
            'free' => ['Livre', 'Adicione quando quiser, sem pedir.'],
            'restricted' => ['Requer permissão', 'Peça uma vez: aprovado, vale em todos os seus projetos.'],
        ])

        @foreach ($groups as $group => [$heading, $hint])
            @php($options = $this->companyData[$group])
            @continue($options === [] && $group !== 'available')

            <flux:card body="inset" variant="soft" aria-labelledby="data-{{ $group }}">
                <flux:card.header>
                    <flux:card.heading id="data-{{ $group }}">{{ $heading }} <span class="font-normal text-zinc-500">· {{ count($options) }}</span></flux:card.heading>
                    <flux:card.subheading>{{ $hint }}</flux:card.subheading>
                </flux:card.header>
                <flux:card.body class="@container p-3">
                <div class="grid grid-cols-1 gap-2 @xl:grid-cols-2">
                @forelse ($options as $option)
                    {{-- @php() one-liners: Blade breaks when a file mixes @php() with an @php block. --}}
                    @php($source = $option->source)
                    @php($fields = $option->kind === App\Enums\GrantableKind::Dataset ? implode(', ', array_column($source->columns, 'name')) : '('.implode(', ', array_column($source->parameters, 'name')).')')
                    {{-- One card per source, icon + name + one line, like an integrations list: the fields show on hover. --}}
                    <div class="t-enter flex items-center gap-3 rounded-lg bg-white p-2.5 shadow-xs ring-1 ring-zinc-950/5 dark:bg-zinc-800 dark:ring-white/10" wire:key="{{ $option->key() }}" title="{{ $fields }}">
                        <div class="flex size-9 shrink-0 items-center justify-center rounded-md bg-zinc-100 text-zinc-500 dark:bg-white/10 dark:text-zinc-300">
                            <flux:icon :icon="$option->kind === App\Enums\GrantableKind::Dataset ? 'table-cells' : 'document-chart-bar'" variant="mini" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5">
                                <span class="truncate text-sm font-medium" title="{{ $source->label }}">{{ $source->label }}</span>
                                <span class="shrink-0 text-xs text-zinc-500">{{ $option->kind->label() }}</span>
                                @if ($group === 'available' && $source->access() === App\Enums\SourceAccess::Open)
                                    <flux:badge size="sm" :color="$source->access()->color()">{{ $source->access()->label() }}</flux:badge>
                                @endif
                            </div>
                            <flux:text class="truncate text-xs">{{ $source->description ?: $fields }}</flux:text>
                        </div>
                        <div class="flex shrink-0 items-center gap-1.5">
                            @if ($option->status)
                                <flux:badge size="sm" :color="$option->status->color()">{{ $option->status->label() }}</flux:badge>
                            @endif
                            @if ($this->canChooseData)
                                @if ($option->removable)
                                    <flux:button size="sm" variant="ghost" icon="x-mark" tooltip="Remover" aria-label="Remover {{ $source->label }}"
                                        wire:click="removeDataSource('{{ $option->kind->value }}', {{ $source->id }})"
                                        wire:confirm="Tirar {{ $source->label }} deste projeto? O app deixa de ler esse dado." />
                                @elseif ($group === 'free')
                                    <flux:button size="sm" icon="plus" aria-label="Usar {{ $source->label }} neste projeto"
                                        wire:click="addDataSource('{{ $option->kind->value }}', {{ $source->id }})">Usar</flux:button>
                                @elseif ($group === 'restricted' && $option->status !== App\Enums\GrantStatus::Pending)
                                    <flux:button size="sm" aria-label="Pedir acesso a {{ $source->label }}"
                                        x-on:click="$dispatch('request-data-access', { type: '{{ $option->kind->value }}', id: {{ $source->id }} })">Pedir</flux:button>
                                @endif
                            @endif
                        </div>
                    </div>
                @empty
                    <x-empty-state class="@xl:col-span-2" icon="circle-stack" heading="Nenhum dado neste projeto ainda" text="Use um livre ou peça acesso aos que precisam de permissão." />
                @endforelse
                </div>
                </flux:card.body>
            </flux:card>
        @endforeach
    </div>

</div>
