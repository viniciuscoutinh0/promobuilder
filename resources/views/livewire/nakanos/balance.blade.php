<div class="contents">
    <flux:modal.trigger name="nakanos">
        <flux:sidebar.item icon:variant="mini" icon="wallet" as="button">
            <x-count :n="$this->nakanos" one="nakano" many="nakanos" />
        </flux:sidebar.item>
    </flux:modal.trigger>

    <flux:modal name="nakanos" :closable="false" class="w-full max-w-sm rounded-3xl! p-2!">
        <div class="relative grid place-items-center overflow-hidden rounded-2xl bg-zinc-50 px-6 pt-10 pb-8 dark:bg-zinc-900">
            {{-- Decorative glow behind the balance. --}}
            <div aria-hidden="true" class="pointer-events-none absolute inset-0 bg-[radial-gradient(60%_55%_at_50%_45%,color-mix(in_oklab,var(--color-accent)_14%,transparent),transparent)]"></div>

            <div class="relative grid size-16 place-items-center rounded-full bg-white shadow-sm ring-1 ring-zinc-200 dark:bg-zinc-800 dark:ring-zinc-700">
                <flux:icon.wallet variant="solid" class="size-7 text-accent" />
            </div>
            <div class="relative mt-5 rounded-lg bg-white px-4 py-2 shadow-sm ring-1 ring-zinc-200 dark:bg-zinc-800 dark:ring-zinc-700">
                <span class="font-mono text-[11px] tracking-widest text-zinc-500 uppercase">Saldo</span>
                <span @class(['ms-2 font-mono text-sm font-medium tabular-nums', 'text-red-600 dark:text-red-400' => $this->nakanos <= 0, 'text-zinc-800 dark:text-white' => $this->nakanos > 0])>
                    {{ \Illuminate\Support\Number::format($this->nakanos, locale: app()->getLocale()) }}
                </span>
            </div>
        </div>

        <div class="px-4 pt-5 text-center">
            <flux:heading size="lg"><x-count :n="$this->nakanos" one="nakano" many="nakanos" /></flux:heading>
            <flux:text class="mt-1">Cada resposta do agente gasta 1 nakano a cada 1.000 tokens. Para receber mais, fale com um admin.</flux:text>
        </div>

        @if ($this->latest->isNotEmpty())
            <ul class="mx-2 mt-5 max-h-52 divide-y divide-zinc-100 overflow-y-auto overscroll-contain text-sm dark:divide-zinc-700/60">
                @foreach ($this->latest as $transaction)
                    @php($subject = $transaction->message?->project?->name ?? $transaction->reason)
                    <li wire:key="nakano-{{ $transaction->id }}" class="flex items-center justify-between gap-3 py-2">
                        <div class="min-w-0">
                            <div class="truncate text-zinc-700 dark:text-zinc-200">{{ $subject ?? $transaction->kind->label() }}</div>
                            <div class="text-xs text-zinc-500">@if ($subject){{ $transaction->kind->label() }} · @endif<x-datetime :value="$transaction->created_at" /></div>
                        </div>
                        <span @class(['shrink-0 font-medium tabular-nums', 'text-green-600 dark:text-green-400' => $transaction->amount > 0, 'text-zinc-500' => $transaction->amount <= 0])>
                            {{ $transaction->amount > 0 ? '+' : '' }}{{ \Illuminate\Support\Number::format($transaction->amount, locale: app()->getLocale()) }}
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="mt-5">
            <flux:modal.close>
                <flux:button variant="primary" class="w-full rounded-xl!">Entendi</flux:button>
            </flux:modal.close>
        </div>
    </flux:modal>
</div>
