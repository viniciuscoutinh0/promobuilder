<div>
    @if ($src)
        <div class="absolute inset-y-3 end-3 z-10 flex w-80 flex-col gap-4 overflow-y-auto rounded-lg border border-zinc-200 bg-white p-4 shadow-lg dark:border-zinc-700 dark:bg-zinc-800">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <flux:heading>{{ $tag === 'deck' ? 'Texto do slide' : '<'.$tag.'>' }}</flux:heading>
                    <flux:text size="sm" class="truncate font-mono">{{ $src }}</flux:text>
                </div>
                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="close" aria-label="Fechar" />
            </div>

            <form wire:submit="apply" class="space-y-4">
                @if ($originalText !== null)
                    <flux:input wire:model="text" label="Texto" />
                @elseif ($tag === 'deck')
                    <flux:text size="sm">Este texto vem dos dados ou do código do deck. Peça a mudança à IA.</flux:text>
                @else
                    <flux:text size="sm">O texto deste elemento vem do código. Peça a mudança à IA.</flux:text>
                @endif

                @if ($classEditable)
                    <flux:textarea wire:model="className" label="Classes Tailwind" rows="3" class="font-mono text-xs" />
                @elseif ($tag !== 'deck')
                    <flux:text size="sm">As classes deste elemento são montadas no código. Peça a mudança à IA.</flux:text>
                @endif

                @if ($originalText !== null || $classEditable)
                    <flux:button type="submit" variant="primary" class="w-full">Aplicar</flux:button>
                @endif
            </form>

            <flux:separator />

            <form wire:submit="ask" class="space-y-2">
                <flux:textarea wire:model="instruction" label="Outra mudança" rows="3" placeholder="Transforme em um card com sombra…" />
                <flux:button type="submit" icon="sparkles" class="w-full">Pedir à IA</flux:button>
            </form>
        </div>
    @endif
</div>
