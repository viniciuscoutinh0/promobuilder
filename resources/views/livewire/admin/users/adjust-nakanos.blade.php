<flux:modal name="users-adjust-nakanos" class="w-full max-w-md">
    <form wire:submit="save" class="space-y-6">
        <div>
            <flux:heading size="lg">Ajustar nakanos</flux:heading>
            @if ($this->user)
                <flux:text class="mt-1">{{ $this->user->name }} tem <x-count :n="$this->user->nakanos" one="nakano" many="nakanos" />.</flux:text>
            @endif
        </div>

        <flux:radio.group wire:model="direction" variant="segmented" label="Ajuste">
            <flux:radio value="add" icon="plus" icon:variant="mini" label="Adicionar" />
            <flux:radio value="remove" icon="minus" icon:variant="mini" label="Remover" />
        </flux:radio.group>

        <div x-data="{ get after() { const t = String($wire.amount).trim(); const n = Number(/^\d{1,3}([.\s]\d{3})+$/.test(t) ? t.replace(/[.\s]/g, '') : t); return Number.isInteger(n) && n > 0 ? {{ (int) $this->user?->nakanos }} + ($wire.direction === 'remove' ? -n : n) : null } }">
            <flux:input inputmode="numeric" wire:model="amount" label="Quantidade" placeholder="1.000" />
            {{-- The balance after the change, so the admin needn't add it up (Working Memory). --}}
            <flux:text size="sm" class="mt-2 tabular-nums" x-show="after !== null" x-cloak>
                Fica com <span class="font-medium text-zinc-800 dark:text-white" x-text="after?.toLocaleString('pt-BR')"></span> nakanos.
            </flux:text>
        </div>
        <flux:input wire:model="reason" label="Motivo" badge="Opcional" placeholder="Projeto do trimestre" />

        <div class="flex justify-end gap-2">
            <flux:modal.close>
                <flux:button variant="ghost">Cancelar</flux:button>
            </flux:modal.close>
            <flux:button type="submit" variant="primary">Salvar</flux:button>
        </div>
    </form>
</flux:modal>
