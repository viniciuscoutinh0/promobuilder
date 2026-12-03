<x-layouts.guest title="Entrar">
    <div class="relative isolate flex min-h-screen flex-col bg-zinc-50 dark:bg-zinc-900">
        {{-- Backdrop grid: 2rem cells in the zinc ramp, faded out towards the edges. --}}
        <div class="pointer-events-none absolute inset-0 -z-10 bg-size-[2rem_2rem] bg-[linear-gradient(to_right,var(--color-zinc-200)_1px,transparent_1px),linear-gradient(to_bottom,var(--color-zinc-200)_1px,transparent_1px)] mask-[radial-gradient(ellipse_at_center,black_35%,transparent_80%)] dark:bg-[linear-gradient(to_right,color-mix(in_oklab,var(--color-white)_6%,transparent)_1px,transparent_1px),linear-gradient(to_bottom,color-mix(in_oklab,var(--color-white)_6%,transparent)_1px,transparent_1px)]" aria-hidden="true"></div>

        <header class="flex items-center justify-between gap-4 px-6 py-4">
            <span class="flex items-center gap-2 text-sm font-semibold text-zinc-800 dark:text-white">
                <span class="flex size-8 items-center justify-center rounded-lg bg-accent text-accent-foreground" aria-hidden="true">
                    <img src="{{ asset('brand/cruz/cruz-64x64.png') }}" alt="" class="size-5">
                </span>
                PromoBuilder
            </span>
            <flux:text size="sm">Problemas para entrar? <span class="font-medium text-zinc-800 dark:text-white">Fale com a TI</span></flux:text>
        </header>

        <main class="flex flex-1 items-center justify-center px-4 py-8">
            <div class="grid w-full max-w-sm rounded-2xl border border-zinc-200 bg-zinc-100 p-1.5 lg:max-w-4xl lg:grid-cols-2 dark:border-zinc-700 dark:bg-[color-mix(in_oklab,var(--color-zinc-800)_60%,var(--color-zinc-900))]">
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

                    {{-- Product loop, one video per theme. preload="none" and the
                         x-init play keep the hidden theme, small screens and reduced motion from downloading it;
                         those see the poster, the frame at 10 s, where playback starts so poster and video agree. --}}
                    @foreach (['light' => 'dark:hidden', 'dark' => 'hidden dark:block'] as $theme => $visibility)
                        <video class="{{ $visibility }} aspect-[4/3] w-full max-w-sm rounded-xl bg-white object-cover shadow-sm ring-1 ring-zinc-900/10 dark:bg-zinc-900 dark:ring-white/10"
                            poster="{{ asset("video/login-{$theme}-poster.jpg") }}" muted loop playsinline preload="none" disablepictureinpicture
                            x-data
                            x-init="if ($el.offsetParent && ! matchMedia('(prefers-reduced-motion: reduce)').matches) { $el.currentTime = 10; $el.play().catch(() => {}) }">
                            <source src="{{ asset("video/login-{$theme}.webm") }}" type="video/webm">
                            <source src="{{ asset("video/login-{$theme}.mp4") }}" type="video/mp4">
                        </video>
                    @endforeach
                </section>
            </div>
        </main>

        <footer class="px-6 py-6 text-center">
            <flux:text size="sm">Acesso restrito a colaboradores da Promofarma.</flux:text>
        </footer>
    </div>
</x-layouts.guest>
