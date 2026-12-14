<div class="p-4">
    <div class="max-w-2xl space-y-8">
        <div>
            <flux:heading size="lg">{{ App\Livewire\Projects\DataAccess::TITLE }}</flux:heading>
            <flux:text>Tabelas e relatórios dos sistemas da casa que o app pode ler. A IA só usa os disponíveis neste projeto.</flux:text>
            @unless ($this->canChoose)
                <flux:text class="mt-1 text-sm">{{ App\Livewire\Projects\DataAccess::ONLY_OWNER }}</flux:text>
            @endunless
        </div>

        @php($groups = [
            'available' => ['Disponível neste projeto', 'O app e a IA já podem usar.'],
            'free' => ['Livre', 'Adicione quando quiser, sem pedir.'],
            'restricted' => ['Requer permissão', 'Peça uma vez: aprovado, vale em todos os seus projetos.'],
        ])

        @foreach ($groups as $group => [$heading, $hint])
            @php($options = $this->options[$group])
            @continue($options === [] && $group !== 'available')

            <section class="space-y-2" aria-labelledby="data-{{ $group }}">
                <div class="flex items-baseline justify-between gap-3">
                    <flux:heading size="sm" id="data-{{ $group }}">{{ $heading }} <span class="font-normal text-zinc-500">· {{ count($options) }}</span></flux:heading>
                    <flux:text class="text-xs">{{ $hint }}</flux:text>
                </div>

                @forelse ($options as $option)
                    @php($source = $option->source)
                    <div class="flex items-start justify-between gap-4 rounded-xl border border-zinc-200 p-3 dark:border-zinc-700" wire:key="{{ $option->key() }}">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="font-medium wrap-anywhere">{{ $source->label }}</span>
                                <flux:badge size="sm" color="zinc">{{ $option->kind->label() }}</flux:badge>
                                @if ($group === 'available' && $source->access() === App\Enums\SourceAccess::Open)
                                    <flux:badge size="sm" :color="$source->access()->color()">{{ $source->access()->label() }}</flux:badge>
                                @endif
                            </div>
                            @if ($source->description)
                                <flux:text class="text-sm">{{ $source->description }}</flux:text>
                            @endif
                            <div class="mt-1 truncate font-mono text-xs text-zinc-500">
                                @if ($option->kind === App\Enums\GrantableKind::Dataset)
                                    {{ implode(', ', array_column($source->columns, 'name')) }}
                                @else
                                    ({{ implode(', ', array_column($source->parameters, 'name')) }})
                                @endif
                            </div>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            @if ($option->status)
                                <flux:badge size="sm" :color="$option->status->color()">{{ $option->status->label() }}</flux:badge>
                            @endif
                            @if ($this->canChoose)
                                @if ($option->removable)
                                    <flux:button size="sm" variant="ghost" wire:click="remove('{{ $option->kind->value }}', {{ $source->id }})"
                                        wire:confirm="Tirar {{ $source->label }} deste projeto? O app deixa de ler esse dado.">Remover</flux:button>
                                @elseif ($group === 'free')
                                    <flux:button size="sm" icon="plus" wire:click="add('{{ $option->kind->value }}', {{ $source->id }})">Usar neste projeto</flux:button>
                                @elseif ($group === 'restricted' && $option->status !== App\Enums\GrantStatus::Pending)
                                    <flux:button size="sm" wire:click="startRequest('{{ $option->kind->value }}', {{ $source->id }})">Pedir acesso</flux:button>
                                @endif
                            @endif
                        </div>
                    </div>
                @empty
                    <flux:text class="text-sm">Nenhum dado ainda. Adicione um livre ou peça acesso aos que precisam de permissão.</flux:text>
                @endforelse
            </section>
        @endforeach
    </div>

    <flux:modal name="data-request" class="w-full max-w-md">
        <form wire:submit="request" class="space-y-5">
            <div>
                <flux:heading size="lg">Pedir acesso</flux:heading>
                <flux:text class="mt-1">Aprovado, vale em todos os seus projetos.</flux:text>
            </div>
            <flux:textarea wire:model="reason" label="Para que o app vai usar?" rows="3" placeholder="Listar os produtos ativos na tela de pedidos." />
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Enviar pedido</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
