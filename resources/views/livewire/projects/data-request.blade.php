<div>
    <flux:modal name="data-request" class="w-full max-w-md">
        <form wire:submit="request" class="space-y-5">
            <div>
                <flux:heading size="lg">Pedir acesso{{ $source ? ': '.$source->label : '' }}</flux:heading>
                <flux:text class="mt-1">Um admin decide. Aprovado, vale em todos os seus projetos.</flux:text>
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
