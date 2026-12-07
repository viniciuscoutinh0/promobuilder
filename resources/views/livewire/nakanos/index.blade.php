<div class="mx-auto max-w-4xl space-y-6 p-6 lg:p-8">
    <div>
        <flux:heading size="xl" level="1">Meus nakanos</flux:heading>
        <flux:text class="mt-1">Cada resposta do agente gasta 1 nakano a cada 1.000 tokens. Para receber mais, fale com um admin.</flux:text>
    </div>

    <flux:card size="sm" class="max-w-xs space-y-1">
        <flux:text>Saldo</flux:text>
        <flux:heading size="xl" @class(['tabular-nums', 'text-red-600! dark:text-red-400!' => $balance <= 0])>
            <x-count :n="$balance" one="nakano" many="nakanos" />
        </flux:heading>
    </flux:card>

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading>Extrato</flux:card.heading>
            <flux:card.subheading><x-count :n="$this->transactions->total()" one="lançamento" many="lançamentos" /></flux:card.subheading>
        </flux:card.header>
        <flux:card.body>
            <flux:table bleed :paginate="$this->transactions">
                <flux:table.columns>
                    <flux:table.column>Quando</flux:table.column>
                    <flux:table.column>Lançamento</flux:table.column>
                    <flux:table.column align="end">Nakanos</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->transactions as $transaction)
                        <flux:table.row :key="$transaction->id">
                            <flux:table.cell class="whitespace-nowrap tabular-nums"><x-datetime :value="$transaction->created_at" /></flux:table.cell>
                            <flux:table.cell class="whitespace-normal">
                                {{ $transaction->kind->label() }}
                                @if ($transaction->message?->project || $transaction->reason)
                                    <div class="text-xs text-zinc-500">{{ $transaction->message?->project?->name ?? $transaction->reason }}</div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end" @class(['font-medium tabular-nums', 'text-green-600 dark:text-green-400' => $transaction->amount > 0])>
                                {{ $transaction->amount > 0 ? '+' : '' }}{{ \Illuminate\Support\Number::format($transaction->amount, locale: app()->getLocale()) }}
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <x-table-empty colspan="3">Nenhum lançamento.</x-table-empty>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card.body>
    </flux:card>
</div>
