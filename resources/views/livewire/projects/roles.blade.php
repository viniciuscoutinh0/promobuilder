<div class="h-full overflow-y-auto p-4">
    <div class="mx-auto max-w-3xl space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="space-y-1">
                <flux:heading size="lg" level="2">Papéis</flux:heading>
                <flux:text>Quem tem cada papel do app. O app também muda isso na tela de permissões dele; aqui é para quando ela não der conta.</flux:text>
            </div>
            <flux:radio.group wire:model.live="environment" variant="segmented" size="sm" aria-label="Ambiente">
                @foreach ($environments as $option)
                    <flux:radio :value="$option->value" :label="$option->label()" />
                @endforeach
            </flux:radio.group>
        </div>

        @if ($this->servedVersion === null)
            <flux:callout icon="information-circle" heading="Nenhuma versão em {{ $this->selectedEnvironment()->label() }} ainda.">
                <flux:callout.text>Os papéis aparecem aqui depois do primeiro build ou da primeira publicação. As atribuições já feitas continuam guardadas.</flux:callout.text>
            </flux:callout>
        @elseif (count($this->roles) === 1)
            <flux:callout icon="information-circle" heading="O app ainda não declara papéis.">
                <flux:callout.text>Peça ao agente algo como "só o TI aprova as solicitações": ele cria os papéis no app.config.json e a tela de permissões do app.</flux:callout.text>
            </flux:callout>
        @endif

        <flux:card body="inset" variant="soft">
            <flux:card.header>
                <flux:card.heading>Papéis do app</flux:card.heading>
                <flux:card.subheading>Valem só em {{ $this->selectedEnvironment()->label() }}. Ter um papel não dá acesso ao app: isso é o Acesso ao app do projeto.</flux:card.subheading>
            </flux:card.header>
            <flux:card.body>
                <flux:table bleed>
                    <flux:table.columns>
                        <flux:table.column>Papel</flux:table.column>
                        <flux:table.column>Quem tem</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($this->roles as $item)
                            <flux:table.row :key="'role-'.$item['name']">
                                <flux:table.cell class="align-top">
                                    <div class="font-mono text-xs">{{ $item['name'] }}</div>
                                    <flux:text size="sm">{{ $item['description'] }}</flux:text>
                                </flux:table.cell>
                                <flux:table.cell>
                                    <div class="flex flex-wrap gap-2">
                                        @forelse ($item['holders'] as $roleHolder)
                                            <flux:badge size="sm" :color="$roleHolder['canOpen'] ? 'zinc' : 'amber'" wire:key="holder-{{ $item['name'] }}-{{ $roleHolder['owner'] ? 'owner' : ($roleHolder['email'] ?? 'g'.$roleHolder['groupId']).'-'.md5((string) json_encode($roleHolder['scope'])) }}">
                                                {{ $roleHolder['groupName'] ? 'Grupo '.$roleHolder['groupName'] : $roleHolder['email'] }}
                                                @if ($roleHolder['scope'])
                                                    <span class="ms-1 opacity-70">· {{ collect($roleHolder['scope'])->map(fn ($value, $key) => "{$key}: {$value}")->implode(', ') }}</span>
                                                @endif
                                                @if ($roleHolder['owner'])
                                                    <span class="ms-1 opacity-70">(dono)</span>
                                                @elseif (! $roleHolder['canOpen'])
                                                    <span class="ms-1">· não pode abrir o app</span>
                                                @endif
                                                @unless ($roleHolder['owner'])
                                                    <flux:badge.close wire:click="revoke('{{ $item['name'] }}', @js($roleHolder['email']), @js($roleHolder['groupId']), @js($roleHolder['scope']))"
                                                        wire:confirm="Tirar o papel {{ $item['name'] }} de {{ $roleHolder['groupName'] ? 'Grupo '.$roleHolder['groupName'] : $roleHolder['email'] }}?"
                                                        aria-label="Tirar o papel {{ $item['name'] }} de {{ $roleHolder['groupName'] ?? $roleHolder['email'] }}" />
                                                @endunless
                                            </flux:badge>
                                        @empty
                                            <flux:text size="sm">Ninguém ainda.</flux:text>
                                        @endforelse
                                    </div>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </flux:card.body>
        </flux:card>

        @if ($this->servedVersion !== null)
            <flux:card variant="soft">
                <form wire:submit="assign" class="space-y-4">
                    <flux:heading size="sm" level="3">Atribuir um papel</flux:heading>
                    <div class="grid gap-4 sm:grid-cols-[12rem_1fr]">
                        <flux:select variant="listbox" wire:model="role" label="Papel" placeholder="Escolha">
                            @foreach ($this->roles as $item)
                                <flux:select.option :value="$item['name']">{{ $item['name'] }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <div class="space-y-2">
                            <flux:radio.group wire:model.live="holder" variant="segmented" size="sm" label="Para">
                                <flux:radio value="email" label="Pessoa" />
                                <flux:radio value="group" label="Grupo" />
                            </flux:radio.group>
                            @if ($holder === 'group')
                                <flux:select variant="listbox" searchable wire:model="groupId" placeholder="Escolha o grupo" aria-label="Grupo">
                                    @foreach ($this->groups as $group)
                                        <flux:select.option :value="$group->id">{{ $group->name }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                                <flux:error name="groupId" />
                            @else
                                <flux:input wire:model="email" type="email" placeholder="pessoa@promofarma.com.br" aria-label="E-mail" />
                                <flux:error name="email" />
                            @endif
                        </div>
                    </div>
                    @if ($this->manifest->scopeKeys() !== [])
                        <div class="grid gap-4 sm:grid-cols-2">
                            <flux:select variant="listbox" clearable wire:model="scopeKey" label="Limitar ao campo" badge="Opcional" placeholder="Todas as linhas"
                                description="Sem limite, o papel vale para todas as linhas que as regras dele alcançam.">
                                @foreach ($this->manifest->scopeKeys() as $key)
                                    <flux:select.option :value="$key">{{ $key }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:input wire:model="scopeValue" label="Valor" badge="Opcional" placeholder="Compras" />
                            <flux:error name="scope" class="sm:col-span-2" />
                        </div>
                    @endif
                    <div class="flex justify-end">
                        <flux:button type="submit" variant="primary">Atribuir</flux:button>
                    </div>
                </form>
            </flux:card>
        @endif

        @if ($this->servedVersion !== null && $this->inactive->isNotEmpty())
            <flux:card variant="soft" class="space-y-2">
                <flux:heading size="sm" level="3">Fora do app.config.json</flux:heading>
                <flux:text size="sm">Papéis que a versão atual não declara. As atribuições ficam guardadas e voltam a valer se o papel voltar.</flux:text>
                <ul class="space-y-1 text-sm">
                    @foreach ($this->inactive as $assignment)
                        <li wire:key="inactive-{{ $assignment->id }}" class="flex items-center justify-between gap-2">
                            <span><span class="font-mono text-xs">{{ $assignment->role }}</span> · {{ $assignment->group ? 'Grupo '.$assignment->group->name : $assignment->email }}</span>
                            <flux:button size="xs" variant="ghost" wire:click="revoke('{{ $assignment->role }}', @js($assignment->email), @js($assignment->group_id), @js($assignment->scopeValues()))"
                                wire:confirm="Apagar a atribuição de {{ $assignment->role }}? Ela não volta se o papel voltar.">Apagar</flux:button>
                        </li>
                    @endforeach
                </ul>
            </flux:card>
        @endif
    </div>
</div>
