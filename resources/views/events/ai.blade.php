{{-- Public landing page of the AI event (no sign-in). Identity band: the whole page commits to one dark
     "engraving ink" look to match the speakers' engraved portraits, so it does not pair light/dark. Gold belongs
     to the hackathon prize only (Von Restorff), so nothing else on the page uses it. --}}
@php
    $talks = [
        ['name' => 'Thiago Tristão', 'photo' => 'thiago-tristao.webp', 'topic' => 'IA no geral', 'title' => 'O que a IA já muda no nosso trabalho', 'summary' => 'Um panorama sem hype: onde a IA entrega hoje, onde ainda erra e como começar a usar no dia a dia.'],
        ['name' => 'Lucas Menezes', 'photo' => 'lucas-menezes.webp', 'topic' => 'Vibe Coding', 'title' => 'Vibe Coding: programar conversando', 'summary' => 'Como descrever o que você quer e deixar a IA escrever o código, sem perder o controle do resultado.'],
        ['name' => 'Jader Vogel', 'photo' => 'jader-vogel.webp', 'topic' => 'Cibersegurança', 'title' => 'Cibersegurança na era da IA', 'summary' => 'Os novos golpes, os dados que nunca devem ir para um prompt e os cuidados que protegem a empresa.'],
        ['name' => 'Vinicius Coutinho', 'photo' => 'vinicius-coutinho.webp', 'topic' => 'Builder e apps com IA', 'title' => 'Do pedido ao app com o Builder', 'summary' => 'Ao vivo: um app interno pronto, com dados da casa, construído só com conversa no Builder.'],
    ];
    $steps = [
        ['title' => 'Escolha um problema real', 'text' => 'Uma tarefa repetida, uma planilha que ninguém aguenta mais, um processo lento da sua área.'],
        ['title' => 'Construa no Builder ou no Studio IA', 'text' => 'Sozinho ou em time. Só valem projetos feitos nas plataformas de IA da Promofarma.'],
        ['title' => 'Apresente o resultado', 'text' => 'Mostre o projeto funcionando. Os três melhores levam troféu e Nakanos.'],
    ];
    // Falling Nakanos behind the hackathon: left (%), size (px), fall time (s), start offset (s), tilt (deg), opacity.
    // They fall down the two sides only, so none crosses the heading or the prize amounts in the middle.
    // Negative delays start each coin mid-fall, so the rain is already going when the section scrolls in.
    $coins = [
        [2, 40, 8, -2, 200, .7], [6, 24, 11, -7.5, -160, .45], [11, 52, 7.5, -5, 240, .85], [16, 28, 10, -1, -120, .5],
        [20, 36, 9, -6.5, 180, .6], [25, 22, 12, -9, -220, .45], [9, 30, 9.5, -3.5, 150, .55], [23, 46, 8.5, -8, -200, .75],
        [74, 28, 10.5, -3, -140, .5], [78, 56, 7, -6, 260, .85], [83, 30, 11.5, -9.5, -180, .5], [88, 44, 8, -1.5, 220, .7],
        [93, 24, 12, -5.5, -200, .45], [97, 38, 9, -7, 170, .6], [81, 22, 10, -0.5, 130, .45], [91, 50, 8.5, -4, -240, .8],
    ];
    $prizes = [
        ['metal' => 'ouro', 'trophy' => 'trophy-ouro.webp', 'amount' => '10.000', 'color' => 'text-amber-300'],
        ['metal' => 'prata', 'trophy' => 'trophy-prata.webp', 'amount' => '7.500', 'color' => 'text-zinc-200'],
        ['metal' => 'bronze', 'trophy' => 'trophy-bronze.webp', 'amount' => '4.500', 'color' => 'text-orange-300'],
    ];
@endphp

@push('styles')
    @vite('resources/js/coin-rain.js')
    <style>
        /* Fine engraving lines behind the page, like a banknote's background. */
        .ink-lines {
            background-image: repeating-linear-gradient(135deg, rgb(255 255 255 / 0.035) 0 1px, transparent 1px 7px);
        }
        @media (prefers-reduced-motion: no-preference) {
            .press { transition: scale var(--duration-quick) var(--ease-out), background-color var(--duration-quick) ease, color var(--duration-quick) ease; }
            .press:active { scale: 0.97; }
            .rise { animation: rise var(--duration-very-slow) var(--ease-out) both; }
            .coin-float { animation: coin-float 6s var(--ease-in-out) infinite alternate; }
            /* Constant motion, so linear: a coin that eases reads as floating, not falling. */
            .coin-drop { animation: coin-drop var(--fall) linear var(--delay) infinite; }
            /* Scroll reveal where the browser can tie it to scroll; elsewhere the content is just there. */
            @supports (animation-timeline: view()) {
                .reveal {
                    animation: rise linear both;
                    animation-timeline: view();
                    animation-range: entry 10% entry 60%;
                }
                /* Podium builds up to the winner: 3rd, then 2nd, then 1st. */
                .reveal-late { animation-range: entry 30% entry 90%; }
                .reveal-last { animation-range: entry 50% cover 35%; }
            }
        }
        /* Reduced motion: the hero still fades in, nothing moves, no coin rain. */
        @media (prefers-reduced-motion: reduce) {
            .rise { animation: fade var(--duration-very-slow) ease both; }
            .coin-rain { display: none; }
        }
        /* The 3D rain (resources/js/coin-rain.js) replaces the flat one once its textures load. */
        [data-coins3d] .coin-rain-flat { display: none; }
        @keyframes rise { from { opacity: 0; transform: translateY(16px); } }
        @keyframes fade { from { opacity: 0; } }
        @keyframes coin-float { to { transform: translateY(-10px) rotate(-3deg); } }
        /* rotateY flips the coin face as it falls; cqh = the rain layer's own height. */
        @keyframes coin-drop {
            from { transform: translateY(-15cqh) rotate(0deg) rotateY(0deg); }
            to { transform: translateY(110cqh) rotate(var(--tilt)) rotateY(720deg); }
        }
    </style>
@endpush

<x-layouts.guest title="IA na Prática · Promofarma">
    <div class="relative isolate min-h-screen overflow-hidden bg-zinc-950 text-zinc-100 [color-scheme:dark]">
        <div class="ink-lines pointer-events-none absolute inset-0 -z-10 mask-[linear-gradient(to_bottom,black,transparent_70%)]" aria-hidden="true"></div>

        <header class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-6 py-5">
            <span class="flex items-center gap-2 text-sm font-semibold">
                <x-brand-mark size="lg" />
                Promofarma
            </span>
            <nav class="flex items-center gap-1 text-sm" aria-label="Seções">
                <a href="#palestras" class="rounded-lg px-3 py-2 text-zinc-400 transition-colors hover:text-white">Palestras</a>
                <a href="#hackathon" class="rounded-lg px-3 py-2 text-zinc-400 transition-colors hover:text-white">Hackathon</a>
            </nav>
        </header>

        <main>
            {{-- Hero --}}
            <section class="mx-auto grid max-w-6xl items-center gap-12 px-6 pt-10 pb-24 lg:grid-cols-[1.1fr_1fr] lg:pt-20">
                <div class="space-y-8">
                    <p class="rise font-mono text-xs tracking-[0.2em] text-blue-300 uppercase">Evento interno · Promofarma</p>
                    <h1 class="rise text-5xl font-semibold tracking-tight text-balance [animation-delay:50ms] sm:text-6xl lg:text-7xl">
                        IA na Prática
                    </h1>
                    <p class="rise max-w-xl text-lg text-pretty text-zinc-400 [animation-delay:90ms]">
                        Quatro palestras para entender a IA, usar com segurança e construir com ela. Depois, um hackathon com
                        <strong class="font-semibold text-amber-300">22.000 Nakanos</strong> em prêmios.
                    </p>
                    <div class="rise flex flex-wrap items-center gap-3 [animation-delay:120ms]">
                        <a href="#hackathon" class="press inline-flex h-12 items-center gap-2 rounded-xl bg-white px-5 font-semibold text-zinc-950 transition-colors hover:bg-zinc-200">
                            Conhecer o hackathon
                            <flux:icon.arrow-down variant="mini" class="size-4" />
                        </a>
                        <a href="#palestras" class="press inline-flex h-12 items-center rounded-xl px-5 font-medium text-zinc-300 ring-1 ring-zinc-700 transition-colors hover:text-white hover:ring-zinc-500">
                            Ver palestras
                        </a>
                    </div>
                    <p class="rise flex items-center gap-2 text-sm text-zinc-500 [animation-delay:140ms]">
                        <flux:icon.calendar-days variant="mini" class="size-4" />
                        Data e local em breve
                    </p>
                </div>

                {{-- The four speakers, as one engraved plate. Hidden on phones: the talk cards right below show them. --}}
                <div class="rise hidden grid-cols-2 gap-2 rounded-3xl sm:grid bg-zinc-900 p-2 ring-1 ring-white/10 [animation-delay:120ms]" aria-hidden="true">
                    @foreach ($talks as $talk)
                        <img src="{{ asset('event-ai/'.$talk['photo']) }}" alt="" width="320" height="320"
                            class="aspect-square w-full rounded-2xl bg-black object-cover">
                    @endforeach
                </div>
            </section>

            {{-- Talks --}}
            <section id="palestras" class="scroll-mt-8 border-t border-white/10 bg-zinc-950/80">
                <div class="mx-auto max-w-6xl px-6 py-24">
                    <div class="mb-12 max-w-2xl space-y-3">
                        <p class="font-mono text-xs tracking-[0.2em] text-blue-300 uppercase">Palestras</p>
                        <h2 class="text-3xl font-semibold tracking-tight text-balance sm:text-4xl">Do panorama à prática, em quatro conversas</h2>
                    </div>

                    <ol class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($talks as $talk)
                            <li class="reveal group flex overflow-hidden rounded-2xl sm:flex-col bg-zinc-900 ring-1 ring-white/10">
                                <div class="w-28 shrink-0 overflow-hidden bg-black sm:w-auto">
                                    <img src="{{ asset('event-ai/'.$talk['photo']) }}" alt="Retrato em gravura de {{ $talk['name'] }}"
                                        width="320" height="320" loading="lazy"
                                        class="h-full w-full object-cover transition-transform sm:aspect-square sm:h-auto duration-(--duration-fast) ease-(--ease-out) [@media(hover:hover)]:group-hover:scale-[1.03]">
                                </div>
                                <div class="flex flex-1 flex-col gap-2 p-4 sm:gap-3 sm:p-5">
                                    <p class="font-mono text-xs tracking-wider text-blue-300 uppercase">{{ $talk['topic'] }}</p>
                                    <h3 class="text-lg leading-snug font-semibold text-balance">{{ $talk['title'] }}</h3>
                                    <p class="text-sm text-pretty text-zinc-400">{{ $talk['summary'] }}</p>
                                    <p class="mt-auto pt-3 text-sm font-medium text-zinc-200">{{ $talk['name'] }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>

            {{-- Hackathon --}}
            <section id="hackathon" class="relative isolate scroll-mt-8 overflow-hidden border-t border-amber-300/20">
                <div class="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_50%_60%,rgb(251_191_36/0.16),transparent_60%)]" aria-hidden="true"></div>
                <canvas data-coin-rain data-face="{{ asset('event-ai/coin-face.webp') }}" data-bump="{{ asset('event-ai/coin-bump.webp') }}"
                    class="coin-rain pointer-events-none absolute inset-0 -z-10 size-full opacity-60 mask-[linear-gradient(to_bottom,black_55%,transparent)] sm:opacity-100" aria-hidden="true"></canvas>
                {{-- Flat fallback while the 3D coins load, or where WebGL is missing. --}}
                <div class="coin-rain coin-rain-flat pointer-events-none absolute inset-0 -z-10 overflow-hidden opacity-60 sm:opacity-100 [container-type:size] mask-[linear-gradient(to_bottom,black_55%,transparent)]" aria-hidden="true">
                    @foreach ($coins as [$left, $size, $fall, $delay, $tilt, $opacity])
                        <img src="{{ asset('nakano.webp') }}" alt="" width="{{ $size }}" height="{{ $size }}" decoding="async"
                            {{-- Phones: half the coins at 60% size, so the narrow column stays readable. --}}
                            @class(['coin-drop absolute top-0 w-[calc(var(--size)*0.6)] will-change-transform sm:block sm:w-(--size)', 'max-sm:hidden' => $loop->odd])
                            style="left: {{ $left }}%; --size: {{ $size }}px; opacity: {{ $opacity }}; --fall: {{ $fall }}s; --delay: {{ $delay }}s; --tilt: {{ $tilt }}deg; transform: translateY(-15cqh)">
                    @endforeach
                </div>

                <div class="mx-auto max-w-6xl space-y-16 px-6 py-24">
                    <div class="mx-auto max-w-2xl space-y-3 text-center">
                        <p class="font-mono text-xs tracking-[0.2em] text-amber-300 uppercase">Hackathon</p>
                        <h2 class="text-3xl font-semibold tracking-tight text-balance sm:text-4xl">Construa com IA. Os três melhores projetos levam o prêmio.</h2>
                        <p class="text-pretty text-zinc-400">
                            Use o Builder ou o Studio IA da Promofarma para resolver um problema de verdade.
                            Os melhores projetos desenvolvidos nessas plataformas ganham troféu e Nakanos.
                        </p>
                    </div>

                    {{-- Podium: 1st in the middle and tallest, 2nd left, 3rd right. The list stays in 1-2-3 order for screen readers. --}}
                    <ol class="mx-auto grid max-w-4xl grid-cols-3 items-end gap-2 sm:gap-6">
                        @foreach ($prizes as $prize)
                            <li @class([
                                'reveal flex flex-col items-center text-center',
                                'order-2 reveal-last' => $loop->iteration === 1,
                                'reveal-late' => $loop->iteration === 2,
                                'order-1' => $loop->iteration === 2,
                                'order-3' => $loop->iteration === 3,
                            ])>
                                <img src="{{ asset('event-ai/'.$prize['trophy']) }}" alt="Troféu de {{ $prize['metal'] }}" width="360" height="632" loading="lazy"
                                    @class([
                                        'h-auto drop-shadow-[0_20px_40px_rgb(0_0_0/0.5)]',
                                        'coin-float w-full max-w-56' => $loop->first,
                                        'w-4/5 max-w-40' => ! $loop->first,
                                    ])>
                                <div @class([
                                    'mt-4 w-full rounded-t-2xl bg-white/[0.04] px-2 ring-1 ring-white/10',
                                    'pt-6 pb-10 sm:pb-16' => $loop->first,
                                    'pt-5 pb-6 sm:pb-8' => ! $loop->first,
                                ])>
                                    <p class="font-mono text-xs tracking-wider text-zinc-400 uppercase">{{ $loop->iteration }}º lugar</p>
                                    <p @class(['mt-2 text-2xl font-semibold tracking-tight tabular-nums sm:text-4xl', $prize['color']])>{{ $prize['amount'] }}</p>
                                    <p class="mt-1 flex items-center justify-center gap-1.5 text-sm text-zinc-400">
                                        <img src="{{ asset('nakano.webp') }}" alt="" width="16" height="16" class="size-4">
                                        Nakanos
                                    </p>
                                </div>
                            </li>
                        @endforeach
                    </ol>

                    <div class="space-y-8">
                        <ol class="grid gap-3 sm:grid-cols-3">
                            @foreach ($steps as $step)
                                <li class="reveal rounded-2xl bg-white/[0.03] p-5 ring-1 ring-white/10">
                                    <span class="font-mono text-sm text-amber-300 tabular-nums">0{{ $loop->iteration }}</span>
                                    <h3 class="mt-2 font-semibold">{{ $step['title'] }}</h3>
                                    <p class="mt-1 text-sm text-pretty text-zinc-400">{{ $step['text'] }}</p>
                                </li>
                            @endforeach
                        </ol>

                        <div class="flex flex-wrap justify-center gap-3">
                            <a href="{{ route('home') }}" class="press inline-flex h-12 items-center gap-2 rounded-xl bg-amber-300 px-5 font-semibold text-zinc-950 transition-colors hover:bg-amber-200">
                                Começar no Builder
                                <flux:icon.arrow-right variant="mini" class="size-4" />
                            </a>
                            <a href="http://studio.ia.promofarma.int" class="press inline-flex h-12 items-center gap-2 rounded-xl px-5 font-medium text-zinc-300 ring-1 ring-zinc-700 transition-colors hover:text-white hover:ring-zinc-500">
                                Abrir o Studio IA
                                <flux:icon.arrow-top-right-on-square variant="mini" class="size-4" />
                            </a>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <footer class="border-t border-white/10">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-6 py-10 text-sm text-zinc-500">
                <p><span class="font-medium text-zinc-300">IA na Prática</span> · Nos vemos lá.</p>
                <p>Promofarma</p>
            </div>
        </footer>
    </div>
</x-layouts.guest>
