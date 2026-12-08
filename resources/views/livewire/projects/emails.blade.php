<div class="h-full overflow-y-auto p-4">
    @if (! $project->emailsEnabled())
        <div class="mx-auto flex max-w-md flex-col items-center gap-4 py-12 text-center">
            <div class="flex size-12 items-center justify-center rounded-xl bg-accent text-accent-foreground">
                <flux:icon.envelope variant="solid" class="size-6" />
            </div>
            <div class="space-y-1">
                <flux:heading size="lg" level="2">Envie e-mails do seu app</flux:heading>
                <flux:text>Avisos, confirmações e notificações para e-mails da empresa, a partir de modelos que o agente escreve com você.</flux:text>
            </div>

            @if (! $this->configured)
                <flux:callout variant="warning" icon="exclamation-triangle" class="w-full text-start" heading="E-mail não configurado pela administração." />
            @endif

            @if ($this->canManage)
                <flux:button variant="primary" class="w-full" wire:click="enable" :disabled="! $this->configured">Ativar</flux:button>
            @else
                <flux:text size="sm">{{ App\Livewire\Projects\Emails::ONLY_OWNER }}</flux:text>
            @endif

            <x-emails.rules :settings="$this->settings" class="w-full text-start" />
        </div>
    @else
        <div class="mx-auto max-w-3xl space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <flux:heading size="lg" level="2">E-mails</flux:heading>
                        <flux:badge size="sm" color="green">Ligado</flux:badge>
                    </div>
                    <flux:text>O app envia e-mails pelos modelos da pasta <code>emails/</code>. Peça ao agente o e-mail que o app deve enviar.</flux:text>
                </div>
                @if ($this->canManage)
                    <flux:button size="sm" wire:click="disable" wire:confirm="Desligar os e-mails? O app para de enviar na hora, inclusive o que estiver na fila.">Desativar</flux:button>
                @endif
            </div>

            @if (! $this->configured)
                <flux:callout variant="warning" icon="exclamation-triangle" heading="E-mail não configurado pela administração.">
                    <flux:callout.text>Enquanto isso, o app não consegue enviar.</flux:callout.text>
                </flux:callout>
            @endif

            <x-emails.rules :settings="$this->settings" />
        </div>
    @endif
</div>
