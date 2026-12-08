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

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:card body="inset" variant="soft" size="sm">
                    <flux:card.header>
                        <flux:card.heading>Enviados hoje</flux:card.heading>
                    </flux:card.header>
                    <flux:card.body class="p-4 text-2xl font-semibold tabular-nums">
                        {{ Illuminate\Support\Number::format($this->sentToday, locale: app()->getLocale()) }}
                        <span class="text-sm font-normal text-zinc-500">de {{ Illuminate\Support\Number::format($this->settings->daily_limit, locale: app()->getLocale()) }}</span>
                    </flux:card.body>
                </flux:card>
                <flux:card body="inset" variant="soft" size="sm">
                    <flux:card.header>
                        <flux:card.heading>Modelos</flux:card.heading>
                    </flux:card.header>
                    <flux:card.body class="p-4 text-2xl font-semibold tabular-nums">{{ count($this->templates) }}</flux:card.body>
                </flux:card>
            </div>

            <flux:card body="inset" variant="soft">
                <flux:card.header>
                    <flux:card.heading>Modelos da última versão</flux:card.heading>
                    <flux:card.subheading>Da pasta <code>emails/</code>. O app escolhe o modelo e preenche os campos.</flux:card.subheading>
                </flux:card.header>
                <flux:card.body>
                    <flux:table bleed>
                        <flux:table.columns>
                            <flux:table.column>Modelo</flux:table.column>
                            <flux:table.column>Assunto</flux:table.column>
                            <flux:table.column>Campos</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @forelse ($this->templates as $template)
                                <flux:table.row :key="$template->name">
                                    <flux:table.cell class="font-mono text-xs">{{ $template->name }}</flux:table.cell>
                                    <flux:table.cell>{{ $template->subject }}</flux:table.cell>
                                    <flux:table.cell class="font-mono text-xs">{{ implode(', ', array_keys($template->variables)) ?: '—' }}</flux:table.cell>
                                </flux:table.row>
                            @empty
                                <x-table-empty colspan="3">Nenhum modelo ainda. Peça ao agente o e-mail que o app deve enviar.</x-table-empty>
                            @endforelse
                        </flux:table.rows>
                    </flux:table>
                </flux:card.body>
            </flux:card>

            <flux:card body="inset" variant="soft">
                <flux:card.header>
                    <flux:card.heading>{{ App\Enums\EmailSendStatus::tryFrom($status)?->label() ?? 'Todos os envios' }}</flux:card.heading>
                    <flux:card.subheading><x-count :n="$this->sends->total()" one="envio" many="envios" /> nos últimos 90 dias. O conteúdo dos e-mails não fica guardado.</flux:card.subheading>
                    <flux:card.actions>
                        <flux:select variant="listbox" size="sm" wire:model.live="status" class="w-40" aria-label="Status">
                            <flux:select.option value="">Todos</flux:select.option>
                            @foreach ($statuses as $option)
                                <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </flux:card.actions>
                </flux:card.header>
                <flux:card.body>
                    <flux:table bleed :paginate="$this->sends">
                        <flux:table.columns>
                            <flux:table.column>Quando</flux:table.column>
                            <flux:table.column>Modelo</flux:table.column>
                            <flux:table.column>Para</flux:table.column>
                            <flux:table.column>Status</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @forelse ($this->sends as $send)
                                <x-emails.send-row :send="$send" wire:key="send-{{ $send->id }}" />
                            @empty
                                <x-table-empty colspan="4">Nenhum envio.</x-table-empty>
                            @endforelse
                        </flux:table.rows>
                    </flux:table>
                </flux:card.body>
            </flux:card>

            <x-emails.rules :settings="$this->settings" />
        </div>
    @endif
</div>
