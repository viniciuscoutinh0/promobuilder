<x-layouts.guest title="Entrar">
    <div class="flex min-h-screen flex-col bg-zinc-50 dark:bg-zinc-900">
        <header class="flex items-center justify-between gap-4 px-6 py-4">
            <span class="flex items-center gap-2 text-sm font-semibold text-zinc-800 dark:text-white">
                <span class="flex size-8 items-center justify-center rounded-lg bg-accent text-accent-foreground" aria-hidden="true">
                    <flux:icon.sparkles variant="mini" />
                </span>
                PromoBuilder
            </span>
            <flux:text size="sm">Problemas para entrar? <span class="font-medium text-zinc-800 dark:text-white">Fale com a TI</span></flux:text>
        </header>

        <main class="flex flex-1 items-center justify-center px-4 py-8">
            <div class="grid w-full max-w-sm rounded-2xl border border-zinc-200 bg-zinc-100 p-1.5 lg:max-w-4xl lg:grid-cols-2 dark:border-zinc-700 dark:bg-zinc-800/60">
                {{-- Sign in --}}
                <section class="flex flex-col items-center justify-center gap-6 rounded-xl bg-white px-6 py-12 text-center shadow-xs ring-1 ring-zinc-900/5 sm:px-10 dark:bg-zinc-800 dark:ring-white/10">
                    <div class="space-y-2">
                        <flux:heading size="xl" level="1">Boas-vindas ao PromoBuilder</flux:heading>
                        <flux:text>Use a sua conta Microsoft da Promofarma, a mesma do e-mail e do Teams.</flux:text>
                    </div>

                    @if (session('error'))
                        <flux:callout variant="danger" icon="exclamation-triangle" :heading="session('error')" text="Se o erro continuar, fale com a TI." class="w-full text-start" />
                    @endif

                    <flux:button :href="route('auth.microsoft.redirect')" :loading="true" class="h-11 w-full"
                        x-data="{ busy: false }"
                        x-on:click="if (busy) { $event.preventDefault(); return } if (! ($event.ctrlKey || $event.metaKey || $event.shiftKey || $event.button !== 0)) busy = true"
                        x-on:pageshow.window="busy = false"
                        x-bind:data-flux-loading="busy"
                        x-bind:aria-busy="busy">
                        {{-- Flux wraps a loading button's content in one span; this keeps the logo beside the label. --}}
                        <span class="inline-flex items-center gap-2">
                            <svg class="size-4 shrink-0" viewBox="0 0 21 21" aria-hidden="true">
                                <rect x="1" y="1" width="9" height="9" fill="#f25022" />
                                <rect x="11" y="1" width="9" height="9" fill="#7fba00" />
                                <rect x="1" y="11" width="9" height="9" fill="#00a4ef" />
                                <rect x="11" y="11" width="9" height="9" fill="#ffb900" />
                            </svg>
                            Entrar com Microsoft
                        </span>
                    </flux:button>

                    <flux:text size="sm">Primeiro acesso? A sua conta é criada ao entrar.</flux:text>
                </section>

                {{-- Product preview: decoration only, hidden from assistive tech and small screens. --}}
                <section class="pointer-events-none hidden flex-col items-center justify-center gap-8 px-8 py-12 lg:flex" aria-hidden="true">
                    <div class="space-y-2 text-center">
                        <flux:heading size="lg">Do pedido ao app numa conversa</flux:heading>
                        <flux:text>Descreva o que precisa. A IA cria, você testa no preview e publica.</flux:text>
                    </div>

                    <div class="relative w-full max-w-sm">
                        <div class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-zinc-900/10 dark:bg-zinc-900 dark:ring-white/10">
                            <div class="flex items-center gap-1.5 border-b border-zinc-100 px-3 py-2 dark:border-zinc-800">
                                <span class="size-2 rounded-full bg-zinc-200 dark:bg-zinc-700"></span>
                                <span class="size-2 rounded-full bg-zinc-200 dark:bg-zinc-700"></span>
                                <span class="size-2 rounded-full bg-zinc-200 dark:bg-zinc-700"></span>
                                <span class="ms-2 text-xs text-zinc-400">Painel de vendas</span>
                            </div>

                            <div class="grid grid-cols-5 text-start">
                                <div class="col-span-2 space-y-2 border-e border-zinc-100 p-3 dark:border-zinc-800">
                                    <div class="ms-auto w-fit max-w-full rounded-lg rounded-ee-sm bg-zinc-100 px-2 py-1.5 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">Vendas por loja, com filtro de mês</div>
                                    <div class="flex items-start gap-1.5">
                                        <span class="mt-0.5 flex size-4 shrink-0 items-center justify-center rounded bg-accent text-accent-foreground">
                                            <flux:icon.sparkles variant="micro" class="size-3" />
                                        </span>
                                        <span class="text-xs text-zinc-600 dark:text-zinc-300">Pronto: gráfico e tabela por loja.</span>
                                    </div>
                                </div>

                                <div class="col-span-3 space-y-3 p-3">
                                    <div class="flex items-center justify-between">
                                        <span class="text-xs font-medium text-zinc-800 dark:text-white">Vendas · março</span>
                                        <span class="rounded bg-zinc-100 px-1.5 py-0.5 text-xs text-zinc-500 dark:bg-zinc-800">Mês</span>
                                    </div>
                                    <div class="flex h-16 items-end gap-1.5">
                                        @foreach ([45, 70, 55, 90, 65, 80] as $height)
                                            <span class="flex-1 rounded-t bg-accent/70" style="height: {{ $height }}%"></span>
                                        @endforeach
                                    </div>
                                    <div class="space-y-1">
                                        @foreach (['Loja Centro', 'Loja Norte'] as $store)
                                            <div class="flex items-center justify-between text-xs text-zinc-500">
                                                <span>{{ $store }}</span>
                                                <span class="h-1.5 w-10 rounded-full bg-zinc-200 dark:bg-zinc-700"></span>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="absolute -bottom-3 start-4 flex items-center gap-1.5 rounded-lg bg-zinc-900 px-2.5 py-1.5 text-xs text-white shadow-md dark:bg-white dark:text-zinc-900">
                            <flux:icon.check-circle variant="micro" class="text-green-400 dark:text-green-600" />
                            Versão 3 publicada
                        </div>
                    </div>
                </section>
            </div>
        </main>

        <footer class="px-6 py-6 text-center">
            <flux:text size="sm">Acesso restrito a colaboradores da Promofarma.</flux:text>
        </footer>
    </div>
</x-layouts.guest>
