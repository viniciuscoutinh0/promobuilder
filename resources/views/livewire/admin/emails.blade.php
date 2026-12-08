<x-admin.page title="E-mail dos apps" subtitle="Provedores pelos quais os apps enviam e-mails, o que está em uso e as regras que todo app segue.">
    <x-slot:actions>
        <flux:button variant="primary" icon="plus" wire:click="createProvider">Novo provedor</flux:button>
    </x-slot:actions>

    @php($active = $this->settings->mail_provider_id)

    @if ($active === null)
        <flux:callout variant="warning" icon="exclamation-triangle" heading="Nenhum provedor em uso.">
            <flux:callout.text>Enquanto não houver, os projetos não conseguem ligar os e-mails e os apps não enviam nada.</flux:callout.text>
        </flux:callout>
    @endif

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading>Provedores</flux:card.heading>
            <flux:card.subheading><x-count :n="$this->providers->count()" one="provedor" many="provedores" />. Só um provedor testado entra em uso, e vale para todos os apps.</flux:card.subheading>
        </flux:card.header>
        <flux:card.body>
            <flux:table bleed>
                <flux:table.columns>
                    <flux:table.column>Nome</flux:table.column>
                    <flux:table.column>Tipo</flux:table.column>
                    <flux:table.column>Remetente</flux:table.column>
                    <flux:table.column>Teste</flux:table.column>
                    <flux:table.column />
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->providers as $provider)
                        <flux:table.row :key="$provider->id">
                            <flux:table.cell class="font-medium">
                                {{ $provider->name }}
                                @if ($provider->id === $active)
                                    <flux:badge size="sm" color="green" class="ms-1">Em uso</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>{{ $provider->driver->label() }}</flux:table.cell>
                            <flux:table.cell class="font-mono text-xs">{{ $provider->from_address }}</flux:table.cell>
                            <flux:table.cell>
                                @if ($provider->isTested())
                                    <flux:badge size="sm" color="green" icon="check">Passou {{ $provider->tested_at->diffForHumans() }}</flux:badge>
                                @else
                                    <flux:badge size="sm" color="amber">Sem teste</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Ações de {{ $provider->name }}" />
                                    <flux:menu>
                                        <flux:menu.item icon="paper-airplane" wire:click="testProvider({{ $provider->id }})">Enviar teste para mim</flux:menu.item>
                                        @if ($provider->id === $active)
                                            <flux:menu.item icon="pause" wire:click="useProvider(null)"
                                                wire:confirm="Tirar {{ $provider->name }} de uso? Os apps param de enviar e-mails até outro provedor entrar em uso.">Tirar de uso</flux:menu.item>
                                        @else
                                            <flux:menu.item icon="check-circle" wire:click="useProvider({{ $provider->id }})" :disabled="! $provider->isTested()">Colocar em uso</flux:menu.item>
                                        @endif
                                        <flux:menu.item icon="pencil-square" wire:click="editProvider({{ $provider->id }})">Editar</flux:menu.item>
                                        <flux:menu.separator />
                                        <flux:menu.item icon="trash" variant="danger" wire:click="deleteProvider({{ $provider->id }})"
                                            wire:confirm="Excluir {{ $provider->name }}?">Excluir</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <x-table-empty colspan="5">Nenhum provedor ainda.</x-table-empty>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card.body>
    </flux:card>

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading>Regras dos apps</flux:card.heading>
            <flux:card.subheading>Os apps só enviam para os domínios da empresa ({{ implode(', ', $this->companyDomains) }}) e para os domínios extras abaixo.</flux:card.subheading>
        </flux:card.header>
        <flux:card.body class="p-4">
            <form wire:submit="saveSettings" class="space-y-4">
                <flux:textarea wire:model="settingsForm.extra_domains" label="Domínios extras" rows="2" placeholder="fornecedor.com.br, parceiro.com"
                    description="Separados por vírgula ou um por linha." />
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="settingsForm.daily_limit" type="number" min="1" label="Limite por dia, por projeto" />
                    <flux:input wire:model="settingsForm.per_minute_limit" type="number" min="1" label="Limite por minuto, por pessoa no app" />
                </div>
                <div class="flex justify-end">
                    <flux:button type="submit">Salvar regras</flux:button>
                </div>
            </form>
        </flux:card.body>
    </flux:card>

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading>Envios dos apps</flux:card.heading>
            <flux:card.subheading><x-count :n="$this->sends->total()" one="envio" many="envios" /> nos últimos 90 dias. O conteúdo dos e-mails não fica guardado.</flux:card.subheading>
            <flux:card.actions class="flex gap-2">
                <flux:select variant="listbox" size="sm" searchable wire:model.live="project" class="w-48" aria-label="Projeto">
                    <flux:select.option value="">Todos os projetos</flux:select.option>
                    @foreach ($this->sendingProjects as $option)
                        <flux:select.option :value="(string) $option->id">{{ $option->name }}</flux:select.option>
                    @endforeach
                </flux:select>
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
                    <flux:table.column>Projeto</flux:table.column>
                    <flux:table.column>Modelo</flux:table.column>
                    <flux:table.column>Para</flux:table.column>
                    <flux:table.column>Status</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($this->sends as $send)
                        <x-emails.send-row :send="$send" with-project wire:key="send-{{ $send->id }}" />
                    @empty
                        <x-table-empty colspan="5">Nenhum envio.</x-table-empty>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card.body>
    </flux:card>

    <flux:modal name="mail-provider-form" class="w-full max-w-lg">
        <form wire:submit="saveProvider" class="space-y-5">
            <flux:heading size="lg">{{ $providerForm->providerId ? 'Editar provedor' : 'Novo provedor' }}</flux:heading>

            <flux:input wire:model="providerForm.name" label="Nome" placeholder="SMTP da casa" />

            <flux:select variant="listbox" wire:model.live="providerForm.driver" label="Tipo">
                @foreach ($drivers as $driver)
                    <flux:select.option :value="$driver->value">{{ $driver->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            @php($driver = $providerForm->selectedDriver())

            <flux:input wire:model="providerForm.from_address" type="email" label="Remetente" placeholder="noreply@promofarma.com.br"
                description="Endereço de onde saem os e-mails de todos os apps. O nome que aparece é o do app." />

            @if ($driver->usesHost())
                <div class="grid grid-cols-[1fr_7rem] gap-3">
                    <flux:input wire:model="providerForm.host" label="Servidor" placeholder="smtp.promofarma.int" />
                    <flux:input wire:model="providerForm.port" type="number" label="Porta" />
                </div>
                <flux:input wire:model="providerForm.username" label="Usuário (opcional)" autocomplete="off" />
            @endif

            @if ($driver->usesAccessKey())
                <div class="grid grid-cols-[1fr_9rem] gap-3">
                    <flux:input wire:model="providerForm.access_key_id" label="Access key id" autocomplete="off" />
                    <flux:input wire:model="providerForm.region" label="Região" placeholder="sa-east-1" />
                </div>
            @endif

            <flux:input wire:model="providerForm.secret" type="password" :label="$driver->secretLabel().($driver->requiresSecret() ? '' : ' (opcional)')"
                autocomplete="new-password" viewable :placeholder="$providerForm->providerId ? 'Manter a atual' : ''" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Salvar</flux:button>
            </div>
        </form>
    </flux:modal>
</x-admin.page>
