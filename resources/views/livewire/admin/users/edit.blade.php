<flux:modal name="users-edit" class="w-full max-w-md">
    <form wire:submit="save" class="space-y-6">
        <div>
            <flux:heading size="lg">{{ $form->user?->name }}</flux:heading>
            <flux:text class="mt-1">{{ $form->user?->email }}</flux:text>
        </div>

        <flux:switch wire:model="form.can_create_projects" label="Pode criar projetos" />
        <flux:switch wire:model="form.is_admin" label="Administrador" />
        <flux:error name="form.is_admin" />

        <flux:input inputmode="numeric" wire:model="form.daily_token_limit" label="Cota diária de tokens" placeholder="300.000"
            description="Vazio usa o limite padrão da plataforma." />

        <flux:pillbox wire:model="form.group_ids" multiple label="Grupos" placeholder="Escolha os grupos">
            @foreach ($this->groups as $group)
                <flux:pillbox.option :value="$group->id">{{ $group->name }}</flux:pillbox.option>
            @endforeach
        </flux:pillbox>

        <div class="flex justify-end gap-2">
            <flux:modal.close>
                <flux:button variant="ghost">Cancelar</flux:button>
            </flux:modal.close>
            <flux:button type="submit" variant="primary">Salvar</flux:button>
        </div>
    </form>
</flux:modal>
