<x-admin.page title="Nakanos" subtitle="O crédito que cada pessoa gasta com o agente: 1 nakano a cada 1.000 tokens.">
    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <aside class="min-w-0 space-y-4 lg:order-last">
            <flux:card body="inset" variant="soft">
                <flux:card.header>
                    <flux:card.heading>Saldo inicial</flux:card.heading>
                    <flux:card.subheading>Quanto uma pessoa recebe no primeiro login.</flux:card.subheading>
                </flux:card.header>
                <flux:card.body>
                    <form wire:submit="saveSettings">
                        <div class="flex items-start gap-2">
                            <flux:input inputmode="numeric" wire:model="initial" aria-label="Saldo inicial" class="min-w-0 flex-1" />
                            <flux:button type="submit" variant="primary">Salvar</flux:button>
                        </div>
                        <flux:error name="initial" />
                    </form>
                </flux:card.body>
            </flux:card>
            <flux:card body="inset" variant="soft">
                <flux:card.header>
                    <flux:card.heading>Ajustar o saldo de alguém</flux:card.heading>
                    <flux:card.subheading>Em Usuários, no menu da pessoa, adicione ou tire nakanos com um motivo.</flux:card.subheading>
                </flux:card.header>
                <flux:card.body>
                    <flux:button size="sm" icon="users" icon:variant="mini" :href="route('admin.users.index')" wire:navigate>Abrir Usuários</flux:button>
                </flux:card.body>
            </flux:card>
        </aside>

        <div class="min-w-0 space-y-4">
            <div class="w-full sm:w-64">
                <flux:select variant="listbox" searchable wire:model.live="filters.user" aria-label="Pessoa">
                    <flux:select.option value="">Todas as pessoas</flux:select.option>
                    @foreach ($this->users as $user)
                        <flux:select.option :value="(string) $user->id" wire:key="user-{{ $user->id }}">{{ $user->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <flux:card body="inset" variant="soft">
                <flux:card.header>
                    <flux:card.heading>{{ $listHeading }}</flux:card.heading>
                    <flux:card.subheading><x-count :n="$this->transactions->total()" one="lançamento" many="lançamentos" /></flux:card.subheading>
                </flux:card.header>
                <flux:card.body>
                    <flux:table bleed :paginate="$this->transactions">
                        <flux:table.columns>
                            <flux:table.column>Quando</flux:table.column>
                            <flux:table.column>Pessoa</flux:table.column>
                            <flux:table.column>Lançamento</flux:table.column>
                            <flux:table.column align="end">Nakanos</flux:table.column>
                        </flux:table.columns>

                        <flux:table.rows>
                            @forelse ($this->transactions as $transaction)
                                <flux:table.row :key="$transaction->id">
                                    <flux:table.cell class="whitespace-nowrap tabular-nums"><x-datetime :value="$transaction->created_at" /></flux:table.cell>
                                    <flux:table.cell>{{ $transaction->user->name }}</flux:table.cell>
                                    <flux:table.cell class="whitespace-normal">
                                        @if ($transaction->message_id !== null)
                                            <flux:link :href="route('admin.chats.show', $transaction->message_id)" wire:navigate>{{ $transaction->kind->label() }}</flux:link>
                                        @else
                                            {{ $transaction->kind->label() }}
                                        @endif
                                        @if ($transaction->reason || $transaction->creator)
                                            <div class="text-xs text-zinc-500">{{ collect([$transaction->reason, $transaction->creator ? 'por '.$transaction->creator->name : null])->filter()->join(' · ') }}</div>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell align="end" @class(['font-medium tabular-nums', 'text-green-600 dark:text-green-400' => $transaction->amount > 0])>
                                        {{ $transaction->amount > 0 ? '+' : '' }}{{ \Illuminate\Support\Number::format($transaction->amount, locale: app()->getLocale()) }}
                                    </flux:table.cell>
                                </flux:table.row>
                            @empty
                                <x-table-empty colspan="4">Nenhum lançamento.</x-table-empty>
                            @endforelse
                        </flux:table.rows>
                    </flux:table>
                </flux:card.body>
            </flux:card>
        </div>
    </div>
</x-admin.page>
