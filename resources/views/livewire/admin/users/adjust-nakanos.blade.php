<flux:modal name="users-adjust-nakanos" class="w-full max-w-md">
    <form wire:submit="save" class="space-y-6">
        <div>
            <flux:heading size="lg">Ajustar nakanos</flux:heading>
            @if ($this->user)
                <flux:text class="mt-1">{{ $this->user->name }} tem <x-count :n="$this->user->nakanos" one="nakano" many="nakanos" />.</flux:text>
            @endif
        </div>

        <flux:input inputmode="numeric" wire:model="amount" label="Quantidade" placeholder="1.000"
            description="Positivo adiciona, negativo remove." />
        <flux:input wire:model="reason" label="Motivo" badge="Opcional" placeholder="Projeto do trimestre" />

        <div class="flex justify-end gap-2">
            <flux:modal.close>
                <flux:button variant="ghost">Cancelar</flux:button>
            </flux:modal.close>
            <flux:button type="submit" variant="primary">Salvar</flux:button>
        </div>
    </form>
</flux:modal>
