<div class="contents">
    <flux:modal.trigger name="nakanos">
        <flux:sidebar.item icon:variant="mini" icon="wallet" as="button" :badge="! $this->person->hasNakanos() ? 'Acabou' : null" badge:color="red">
            <x-count :n="$this->person->nakanos" one="nakano" many="nakanos" />
        </flux:sidebar.item>
    </flux:modal.trigger>

    <flux:modal name="nakanos" :closable="false" class="w-full max-w-sm">
        <div class="relative grid place-items-center overflow-hidden rounded-lg bg-zinc-50 px-6 pt-10 pb-8 dark:bg-zinc-900">
            {{-- A gold glow, the coin's own color; none once the coin turns gray. --}}
            @if ($this->person->hasNakanos())
                <div aria-hidden="true" class="pointer-events-none absolute inset-0 bg-[radial-gradient(55%_50%_at_50%_45%,color-mix(in_oklab,var(--color-amber-400)_28%,transparent),transparent)] dark:bg-[radial-gradient(55%_50%_at_50%_45%,color-mix(in_oklab,var(--color-amber-500)_18%,transparent),transparent)]"></div>

                {{-- Confetti falls behind the coin while the modal is open: [left %, delay s, duration s, spin deg, color]. --}}
                @foreach ([[6, 0, 3.2, 320, 'amber-300'], [14, 1.4, 2.6, -260, 'yellow-300'], [22, 0.6, 3.6, 400, 'orange-300'], [31, 2.1, 2.9, -340, 'amber-400'], [39, 0.2, 3.4, 280, 'yellow-200'], [47, 1.7, 2.7, -300, 'amber-300'], [55, 0.9, 3.1, 360, 'orange-200'], [63, 2.4, 2.8, -280, 'yellow-300'], [71, 0.4, 3.5, 300, 'amber-400'], [79, 1.2, 3, -380, 'yellow-200'], [87, 2.7, 2.6, 260, 'orange-300'], [94, 0.8, 3.3, -320, 'amber-300']] as [$x, $delay, $duration, $spin, $color])
                    <span aria-hidden="true" class="t-confetti" style="--x: {{ $x }}%; --d: {{ $delay }}s; --t: {{ $duration }}s; --r: {{ $spin }}deg; --c: var(--color-{{ $color }})"></span>
                @endforeach
            @endif

            <img src="{{ asset('nakano.webp') }}" alt="" width="112" height="112" decoding="async" @class(['t-coin-in relative size-28 drop-shadow-lg', 'opacity-60 grayscale' => ! $this->person->hasNakanos()]) />
        </div>

        <div class="pt-5 text-center">
            <flux:heading size="lg"><x-count :n="$this->person->nakanos" one="nakano" many="nakanos" /></flux:heading>
            @if (! $this->person->hasNakanos())
                <flux:text class="mt-1 text-red-600 dark:text-red-400">Seus nakanos acabaram. Peça mais a um admin.</flux:text>
            @else
                <flux:text class="mt-1">Cada resposta do agente gasta 1 nakano a cada {{ \Illuminate\Support\Number::format(\App\Models\NakanoTransaction::TOKENS_PER_NAKANO, locale: app()->getLocale()) }} tokens. Para receber mais, fale com um admin.</flux:text>
            @endif
        </div>

        @if ($this->latest->isNotEmpty())
            <ul class="mt-5 max-h-52 divide-y divide-zinc-100 overflow-y-auto overscroll-contain text-sm dark:divide-zinc-700/60">
                @foreach ($this->latest as $transaction)
                    @php($subject = $transaction->message?->project?->name ?? $transaction->reason)
                    <li wire:key="nakano-{{ $transaction->id }}" class="flex items-center justify-between gap-3 py-2">
                        <div class="min-w-0">
                            <div class="truncate text-zinc-700 dark:text-zinc-200">{{ $subject ?? $transaction->kind->label() }}</div>
                            <div class="text-xs text-zinc-500">@if ($subject){{ $transaction->kind->label() }} · @endif<x-datetime :value="$transaction->created_at" /></div>
                        </div>
                        <x-nakanos.amount :amount="$transaction->amount" class="shrink-0" />
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="mt-5">
            <flux:modal.close>
                <flux:button variant="primary" class="w-full">Entendi</flux:button>
            </flux:modal.close>
        </div>
    </flux:modal>
</div>
