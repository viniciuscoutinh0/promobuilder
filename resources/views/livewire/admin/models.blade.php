<x-admin.page title="Modelos de IA" subtitle="Provedores, chaves e modelos que o agente usa, com o preço de cada modelo para calcular o custo dos chats.">
    <x-slot:actions>
        <flux:button icon="plus" wire:click="createProvider">Novo provedor</flux:button>
        <flux:button variant="primary" icon="plus" wire:click="createModel" :disabled="$this->providers->isEmpty()">Novo modelo</flux:button>
    </x-slot:actions>

    @if (($usage['code'] ?? null) === null)
        <flux:callout variant="warning" icon="exclamation-triangle" heading="Nenhum modelo em uso pelo agente de código.">
            <flux:callout.text>Enquanto não houver, o chat responde que a IA não está configurada.</flux:callout.text>
        </flux:callout>
    @endif

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading>Em uso</flux:card.heading>
            <flux:card.subheading>Trocar o modelo roda um teste antes. Antes de trocar de família de modelo, rode <code>promobuilder:eval</code>.</flux:card.subheading>
        </flux:card.header>
        <flux:card.body class="grid gap-4 p-4 sm:grid-cols-2">
            @foreach ($roles as $role)
                <form wire:submit="assign('{{ $role->value }}')" class="flex min-w-0 items-end gap-2" wire:key="role-{{ $role->value }}">
                    <div class="min-w-0 flex-1">
                        <flux:select variant="listbox" wire:model="usage.{{ $role->value }}" :label="$role->label()" :description="$role->description()"
                            :placeholder="$role->fallback() === null ? 'Escolha um modelo' : 'Mesmo do '.mb_lcfirst($role->fallback()->label())">
                            @if ($role->fallback() !== null)
                                <flux:select.option value="">Mesmo do {{ mb_lcfirst($role->fallback()->label()) }}</flux:select.option>
                            @endif
                            @foreach ($this->models as $model)
                                <flux:select.option :value="$model->id" wire:key="role-{{ $role->value }}-{{ $model->id }}">{{ $model->provider->name }} · {{ $model->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                    <flux:button type="submit" class="shrink-0">Salvar</flux:button>
                </form>
            @endforeach
        </flux:card.body>
    </flux:card>

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading>Provedores</flux:card.heading>
            <flux:card.subheading><x-count :n="$this->providers->count()" one="provedor" many="provedores" /></flux:card.subheading>
        </flux:card.header>
        <flux:card.body>
            <flux:table bleed>
                <flux:table.columns>
                    <flux:table.column>Nome</flux:table.column>
                    <flux:table.column>Tipo</flux:table.column>
                    <flux:table.column>Chave</flux:table.column>
                    <flux:table.column align="end">Modelos</flux:table.column>
                    <flux:table.column />
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->providers as $provider)
                        <flux:table.row :key="$provider->id">
                            <flux:table.cell class="font-medium">{{ $provider->name }}</flux:table.cell>
                            <flux:table.cell>{{ $provider->driver->label() }}</flux:table.cell>
                            <flux:table.cell>
                                @if ($provider->key_hint)
                                    <span class="font-mono text-xs">…{{ $provider->key_hint }}</span>
                                @else
                                    <span class="text-zinc-500">Sem chave</span>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $provider->models_count }}</flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Ações de {{ $provider->name }}" />
                                    <flux:menu>
                                        <flux:menu.item icon="pencil-square" wire:click="editProvider({{ $provider->id }})">Editar</flux:menu.item>
                                        <flux:menu.item icon="trash" variant="danger" wire:click="deleteProvider({{ $provider->id }})"
                                            wire:confirm="Excluir {{ $provider->name }} e os modelos dele? As respostas desses modelos passam a mostrar custo desconhecido.">Excluir</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <x-table-empty colspan="5" icon="cpu-chip">Nenhum provedor ainda.</x-table-empty>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card.body>
    </flux:card>

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading>Modelos</flux:card.heading>
            <flux:card.subheading>Preços em US$ por 1 milhão de tokens. Sem preço, o custo das respostas aparece como desconhecido.</flux:card.subheading>
        </flux:card.header>
        <flux:card.body>
            <flux:table bleed>
                <flux:table.columns>
                    <flux:table.column>Modelo</flux:table.column>
                    <flux:table.column>Provedor</flux:table.column>
                    <flux:table.column align="end">Input</flux:table.column>
                    <flux:table.column align="end">Cache lido</flux:table.column>
                    <flux:table.column align="end">Cache escrito</flux:table.column>
                    <flux:table.column align="end">Output</flux:table.column>
                    <flux:table.column />
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->models as $model)
                        <flux:table.row :key="$model->id">
                            <flux:table.cell class="font-medium">
                                <span class="font-mono text-xs">{{ $model->name }}</span>
                                @if (in_array($model->id, $this->inUse, true))
                                    <flux:badge size="sm" color="green" class="ms-1">Em uso</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>{{ $model->provider->name }}</flux:table.cell>
                            @foreach (['input_price', 'cache_read_price', 'cache_write_price', 'output_price'] as $column)
                                <flux:table.cell align="end" class="tabular-nums">
                                    {{ $model->{$column} === null ? '—' : \Illuminate\Support\Number::format((float) $model->{$column}, maxPrecision: 4, locale: app()->getLocale()) }}
                                </flux:table.cell>
                            @endforeach
                            <flux:table.cell align="end">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Ações de {{ $model->name }}" />
                                    <flux:menu>
                                        <flux:menu.item icon="signal" wire:click="testModel({{ $model->id }})">Testar</flux:menu.item>
                                        <flux:menu.item icon="pencil-square" wire:click="editModel({{ $model->id }})">Editar</flux:menu.item>
                                        <flux:menu.item icon="trash" variant="danger" wire:click="deleteModel({{ $model->id }})"
                                            wire:confirm="Excluir {{ $model->name }}? As respostas dele passam a mostrar custo desconhecido.">Excluir</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <x-table-empty colspan="7" icon="cpu-chip">Nenhum modelo ainda.</x-table-empty>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card.body>
    </flux:card>

    <flux:modal name="ai-provider-form" class="w-full max-w-lg">
        <form wire:submit="saveProvider" class="space-y-5">
            <flux:heading size="lg">{{ $providerForm->providerId ? 'Editar provedor' : 'Novo provedor' }}</flux:heading>

            <flux:input wire:model="providerForm.name" label="Nome" placeholder="OpenAI" />

            <flux:select variant="listbox" wire:model.live="providerForm.driver" label="Tipo">
                @foreach ($drivers as $driver)
                    <flux:select.option :value="$driver->value">{{ $driver->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            @php($driver = $providerForm->selectedDriver())

            <flux:input wire:model="providerForm.api_key" type="password" label="Chave da API" :badge="$providerForm->providerId || ! $driver->requiresKey() ? 'Opcional' : null"
                :description="$providerForm->providerId ? 'Deixe vazio para manter a atual.' : null" autocomplete="new-password" viewable />

            <flux:input wire:model="providerForm.url" type="url" label="URL" :badge="$driver->requiresUrl() ? null : 'Opcional'" :placeholder="$driver->urlPlaceholder()" />

            @if ($driver->hasApiVersion())
                <flux:input wire:model="providerForm.api_version" label="Versão da API" placeholder="2025-04-01-preview" />
            @endif

            @if ($driver->hasStore())
                <flux:switch wire:model="providerForm.store" label="Guardar as respostas na OpenAI"
                    description="Desligado, a OpenAI não guarda o conteúdo das conversas." />
            @endif

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Salvar</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="ai-model-form" class="w-full max-w-lg">
        <form wire:submit="saveModel" class="space-y-5">
            <flux:heading size="lg">{{ $modelForm->modelId ? 'Editar modelo' : 'Novo modelo' }}</flux:heading>

            <flux:select variant="listbox" wire:model="modelForm.ai_provider_id" label="Provedor">
                @foreach ($this->providers as $provider)
                    <flux:select.option :value="$provider->id">{{ $provider->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:input wire:model="modelForm.name" label="Nome do modelo" description="Exatamente como a API do provedor espera." placeholder="gpt-6.1-sol" class="font-mono" />

            <flux:fieldset>
                <flux:legend>Preço em US$ por 1 milhão de tokens</flux:legend>
                <div class="grid grid-cols-2 gap-3">
                    <flux:input wire:model="modelForm.input_price" inputmode="decimal" label="Input" />
                    <flux:input wire:model="modelForm.output_price" inputmode="decimal" label="Output" />
                    <flux:input wire:model="modelForm.cache_read_price" inputmode="decimal" label="Cache lido" description="Vazio: cobra como input." />
                    <flux:input wire:model="modelForm.cache_write_price" inputmode="decimal" label="Cache escrito" description="Vazio: cobra como input." />
                </div>
            </flux:fieldset>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Salvar</flux:button>
            </div>
        </form>
    </flux:modal>
</x-admin.page>
