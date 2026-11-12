@push('styles')
    <style>
        @keyframes bh-breathe {

            0%,
            100% {
                opacity: .4;
            }

            50% {
                opacity: .95;
            }
        }

        @keyframes bh-shimmer {

            0%,
            100% {
                opacity: .2;
            }

            50% {
                opacity: .85;
            }
        }

        @keyframes bh-orbit {
            to {
                transform: rotate(360deg);
            }
        }

        @keyframes sky-twinkle {

            0%,
            100% {
                opacity: .25;
            }

            50% {
                opacity: .9;
            }
        }

        @keyframes sky-drift {
            to {
                background-position: 600px 300px;
            }
        }

        .bh-breathe {
            animation: bh-breathe 9s ease-in-out infinite;
        }

        .bh-breathe-late {
            animation: bh-breathe 9s ease-in-out 3s infinite;
        }

        .bh-shimmer {
            animation: bh-shimmer 5s ease-in-out infinite;
        }

        .bh-shimmer-late {
            animation: bh-shimmer 6.5s ease-in-out 1.5s infinite;
        }

        .bh-orbit,
        .bh-orbit-slow {
            transform-origin: 200px 200px;
        }

        .bh-orbit {
            animation: bh-orbit 11s linear infinite;
        }

        .bh-orbit-slow {
            animation: bh-orbit 17s linear infinite reverse;
        }

        .sky-twinkle {
            animation: sky-twinkle 5s ease-in-out infinite;
        }

        .sky-twinkle-late {
            animation: sky-twinkle 7s ease-in-out 2.5s infinite;
        }

        .sky-drift {
            animation: sky-drift 240s linear infinite;
        }

        @media (prefers-reduced-motion: reduce) {

            .bh-breathe,
            .bh-breathe-late,
            .bh-shimmer,
            .bh-shimmer-late,
            .bh-orbit,
            .bh-orbit-slow,
            .sky-twinkle,
            .sky-twinkle-late,
            .sky-drift {
                animation: none;
            }
        }
    </style>
@endpush

<div class="relative isolate flex min-h-screen flex-col overflow-hidden bg-zinc-950">

    <div
        aria-hidden="true"
        class="pointer-events-none absolute inset-x-0 -top-40 -z-10 h-184 blur-3xl [animation-duration:11s] motion-safe:animate-pulse bg-[radial-gradient(ellipse_55%_45%_at_65%_5%,color-mix(in_oklab,var(--color-accent)_38%,transparent),transparent_70%),radial-gradient(ellipse_45%_40%_at_25%_20%,color-mix(in_oklab,color-mix(in_oklab,var(--color-accent)_70%,black)_30%,transparent),transparent_70%),radial-gradient(ellipse_40%_35%_at_80%_35%,color-mix(in_oklab,color-mix(in_oklab,var(--color-accent)_60%,white)_22%,transparent),transparent_70%)]"
    >
    </div>

    <div
        aria-hidden="true"
        class="pointer-events-none absolute inset-0 -z-10 opacity-70 sky-drift bg-repeat bg-size-[180px_180px] bg-[radial-gradient(1px_1px_at_18px_32px,white,transparent),radial-gradient(1px_1px_at_96px_14px,white,transparent),radial-gradient(1px_1px_at_52px_120px,white,transparent),radial-gradient(1px_1px_at_148px_74px,white,transparent),radial-gradient(1px_1px_at_124px_160px,white,transparent),radial-gradient(1px_1px_at_74px_58px,white,transparent)]"
    >
    </div>

    <div
        aria-hidden="true"
        class="pointer-events-none absolute inset-0 -z-10 opacity-60 bg-repeat bg-size-[300px_300px] bg-[radial-gradient(1.5px_1.5px_at_44px_86px,white,transparent),radial-gradient(1.5px_1.5px_at_226px_46px,white,transparent),radial-gradient(1.5px_1.5px_at_162px_248px,white,transparent),radial-gradient(1.5px_1.5px_at_282px_186px,white,transparent)]"
    >
    </div>

    <div
        aria-hidden="true"
        class="pointer-events-none absolute inset-0 -z-10 sky-twinkle bg-repeat bg-size-[460px_460px] bg-[radial-gradient(2px_2px_at_96px_142px,white,transparent),radial-gradient(2px_2px_at_368px_96px,white,transparent),radial-gradient(2.5px_2.5px_at_214px_372px,white,transparent)]"
    >
    </div>

    <div
        aria-hidden="true"
        class="pointer-events-none absolute inset-0 -z-10 sky-twinkle-late bg-repeat bg-size-[620px_620px] bg-[radial-gradient(2.5px_2.5px_at_142px_486px,color-mix(in_oklab,var(--color-accent)_20%,white),transparent),radial-gradient(2px_2px_at_512px_224px,color-mix(in_oklab,var(--color-accent)_35%,white),transparent)]"
    >
    </div>

    <div
        aria-hidden="true"
        class="pointer-events-none absolute inset-0 -z-10 bg-[radial-gradient(ellipse_80%_70%_at_50%_45%,transparent,rgb(9_9_11/0.85))]"
    >
    </div>

    <div class="mx-auto grid w-full max-w-6xl grow grid-cols-1 items-center gap-16 px-6 py-24 lg:grid-cols-2 lg:gap-12">

        <div class="flex flex-col items-center gap-8 text-center lg:items-start lg:text-left">
            <div class="flex flex-col items-center gap-5 lg:items-start">
                <span
                    class="rounded-full border border-white/10 bg-white/5 px-3 py-1 font-mono text-xs uppercase tracking-[0.2em] text-zinc-300 shadow-[inset_0_1px_0_0_rgb(255_255_255/0.08)] backdrop-blur-md"
                >
                    {{ config('app.name') }}
                </span>

                <h1 class="text-balance text-4xl/[1.1] font-semibold tracking-tight text-white sm:text-5xl/[1.05]">
                    Um boilerplate para
                    <span
                        class="bg-linear-to-r from-white via-[color-mix(in_oklab,var(--color-accent)_35%,white)] to-accent bg-clip-text text-transparent"
                    >ideias
                        grandes</span>
                </h1>

                <p class="max-w-prose text-pretty text-lg/relaxed text-zinc-400">
                    Laravel, Livewire e Flux já alinhados às convenções do time.
                    O mapa fica em <span class="font-mono text-zinc-200">.ai/rules</span> — todo agente lê antes de
                    escrever a primeira linha.
                </p>
            </div>

            <div class="relative w-full max-w-lg">
                <div
                    aria-hidden="true"
                    class="bh-breathe pointer-events-none absolute -inset-1 rounded-3xl bg-linear-to-tr from-transparent via-transparent to-accent/40 blur-lg"
                >
                </div>

                <div
                    class="relative rounded-2xl bg-linear-to-tr from-white/10 via-white/6 to-accent/60 p-px shadow-[0_25px_50px_-12px_rgb(0_0_0/0.75)]">
                    <div
                        class="overflow-hidden rounded-[calc(1rem-1px)] bg-zinc-950/70 text-left shadow-[inset_0_1px_0_0_rgb(255_255_255/0.08)] backdrop-blur-xl">
                        <div class="flex items-center gap-2 border-b border-white/8 px-4 py-2.5">
                            <span class="size-2.5 rounded-full bg-white/20"></span>
                            <span class="size-2.5 rounded-full bg-white/20"></span>
                            <span class="size-2.5 rounded-full bg-white/20"></span>
                            <span class="ml-2 font-mono text-xs text-zinc-400">stack.json</span>
                        </div>

                        <div class="overflow-x-auto px-4 py-4 font-mono text-sm/relaxed">
                            <div class="flex gap-4">
                                <div class="select-none text-right tabular-nums text-zinc-600">
                                    @for ($line = 1; $line <= count($this->versions) + 2; $line++)
                                        <div>{{ $line }}</div>
                                    @endfor
                                </div>

                                <div>
                                    <div class="text-zinc-500">{</div>

                                    @foreach ($this->versions as $name => $version)
                                        <div class="whitespace-nowrap pl-4">
                                            <span class="text-accent-content">"{{ $name }}"</span><span
                                                class="text-zinc-500"
                                            >:</span>
                                            <span
                                                class="text-[color-mix(in_oklab,var(--color-accent)_25%,white)]">"{{ $version }}"</span><span
                                                class="text-zinc-500"
                                            >{{ $loop->last ? '' : ',' }}</span>
                                        </div>
                                    @endforeach

                                    <div class="text-zinc-500">}</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-center gap-3 mt-6 lg:justify-start">
                    <flux:button
                        href="https://laravel.com/docs"
                        target="_blank"
                        variant="primary"
                        icon="book-open"
                    >
                        Laravel
                    </flux:button>

                    <flux:button
                        href="https://fluxui.dev/components"
                        target="_blank"
                        variant="ghost"
                        icon="squares-2x2"
                    >
                        Flux
                    </flux:button>

                    <flux:button
                        href="https://github.com/Promofarma/laravel-boilerplate"
                        target="_blank"
                        variant="ghost"
                        icon="link"
                        class="flex-1"
                    >
                        GitHub
                    </flux:button>
                </div>

            </div>
        </div>

        <div class="order-first flex min-w-0 justify-center lg:order-last">
            <svg
                aria-hidden="true"
                viewBox="0 0 400 400"
                class="w-full max-w-72 sm:max-w-96 lg:max-w-104"
            >

                <defs>
                    <radialGradient id="bh-halo">
                        <stop
                            offset="30%"
                            style="stop-color: var(--color-accent); stop-opacity: .28"
                        />
                        <stop
                            offset="65%"
                            style="stop-color: var(--color-accent); stop-opacity: .09"
                        />
                        <stop
                            offset="100%"
                            style="stop-color: var(--color-accent); stop-opacity: 0"
                        />
                    </radialGradient>

                    <linearGradient
                        id="bh-disk"
                        x1="0"
                        y1="0"
                        x2="1"
                        y2="0"
                    >
                        <stop
                            offset="0%"
                            style="stop-color: color-mix(in oklab, var(--color-accent) 40%, black)"
                        />
                        <stop
                            offset="16%"
                            style="stop-color: color-mix(in oklab, var(--color-accent) 35%, white)"
                        />
                        <stop
                            offset="38%"
                            style="stop-color: var(--color-accent)"
                        />
                        <stop
                            offset="70%"
                            style="stop-color: color-mix(in oklab, var(--color-accent) 60%, black)"
                        />
                        <stop
                            offset="100%"
                            style="stop-color: color-mix(in oklab, var(--color-accent) 35%, black)"
                        />
                    </linearGradient>

                    <linearGradient
                        id="bh-core"
                        x1="0"
                        y1="0"
                        x2="1"
                        y2="0"
                    >
                        <stop
                            offset="0%"
                            style="stop-color: color-mix(in oklab, var(--color-accent) 55%, white); stop-opacity: .35"
                        />
                        <stop
                            offset="20%"
                            style="stop-color: white; stop-opacity: .85"
                        />
                        <stop
                            offset="45%"
                            style="stop-color: color-mix(in oklab, var(--color-accent) 25%, white); stop-opacity: .7"
                        />
                        <stop
                            offset="75%"
                            style="stop-color: color-mix(in oklab, var(--color-accent) 70%, black); stop-opacity: .35"
                        />
                        <stop
                            offset="100%"
                            style="stop-color: color-mix(in oklab, var(--color-accent) 50%, black); stop-opacity: .2"
                        />
                    </linearGradient>

                    <filter
                        id="bh-soft"
                        x="-40%"
                        y="-300%"
                        width="180%"
                        height="700%"
                    >
                        <feGaussianBlur stdDeviation="10" />
                    </filter>
                    <filter
                        id="bh-mid"
                        x="-40%"
                        y="-300%"
                        width="180%"
                        height="700%"
                    >
                        <feGaussianBlur stdDeviation="3.5" />
                    </filter>
                    <filter
                        id="bh-fine"
                        x="-100%"
                        y="-100%"
                        width="300%"
                        height="300%"
                    >
                        <feGaussianBlur stdDeviation="1.2" />
                    </filter>

                    <radialGradient id="bh-hot">
                        <stop
                            offset="0%"
                            style="stop-color: white; stop-opacity: .9"
                        />
                        <stop
                            offset="45%"
                            style="stop-color: color-mix(in oklab, var(--color-accent) 30%, white); stop-opacity: .45"
                        />
                        <stop
                            offset="100%"
                            style="stop-color: var(--color-accent); stop-opacity: 0"
                        />
                    </radialGradient>

                    <mask id="bh-ring-mask">
                        <ellipse
                            cx="200"
                            cy="200"
                            rx="154"
                            ry="28"
                            fill="none"
                            stroke="white"
                            stroke-width="32"
                            filter="url(#bh-mid)"
                        />
                    </mask>
                    <mask id="bh-front-mask">
                        <path
                            d="M46 206 A 154 28 0 0 0 354 206"
                            fill="none"
                            stroke="white"
                            stroke-width="24"
                            filter="url(#bh-mid)"
                        />
                    </mask>
                </defs>

                <circle
                    cx="200"
                    cy="200"
                    r="185"
                    fill="url(#bh-halo)"
                    class="bh-breathe"
                />

                <path
                    d="M192 132 L172 34 L228 34 L208 132 Z"
                    fill="url(#bh-halo)"
                    filter="url(#bh-soft)"
                    class="bh-breathe"
                />
                <path
                    d="M192 268 L172 366 L228 366 L208 268 Z"
                    fill="url(#bh-halo)"
                    filter="url(#bh-soft)"
                    class="bh-breathe-late"
                />

                <path
                    d="M126 200 A 74 126 0 0 1 274 200"
                    fill="none"
                    stroke="color-mix(in oklab, var(--color-accent) 40%, white)"
                    stroke-width="1.5"
                    opacity=".35"
                    filter="url(#bh-fine)"
                />
                <path
                    d="M126 200 A 74 126 0 0 0 274 200"
                    fill="none"
                    stroke="color-mix(in oklab, var(--color-accent) 40%, white)"
                    stroke-width="1.5"
                    opacity=".28"
                    filter="url(#bh-fine)"
                />


                <ellipse
                    cx="200"
                    cy="200"
                    rx="154"
                    ry="28"
                    fill="none"
                    stroke="url(#bh-disk)"
                    stroke-width="34"
                    filter="url(#bh-soft)"
                />
                <ellipse
                    cx="200"
                    cy="200"
                    rx="154"
                    ry="28"
                    fill="none"
                    stroke="url(#bh-core)"
                    stroke-width="9"
                    filter="url(#bh-mid)"
                />
                <ellipse
                    cx="200"
                    cy="200"
                    rx="154"
                    ry="28"
                    fill="none"
                    stroke="url(#bh-core)"
                    stroke-width="4"
                    filter="url(#bh-fine)"
                    class="bh-shimmer"
                />


                <g mask="url(#bh-ring-mask)">
                    <g class="bh-orbit">
                        <ellipse
                            cx="326"
                            cy="200"
                            rx="86"
                            ry="54"
                            fill="url(#bh-hot)"
                        />
                    </g>
                    <g class="bh-orbit-slow">
                        <ellipse
                            cx="88"
                            cy="200"
                            rx="70"
                            ry="46"
                            fill="url(#bh-hot)"
                            opacity=".65"
                        />
                    </g>
                </g>

                <circle
                    cx="200"
                    cy="200"
                    r="58"
                    fill="black"
                />
                <circle
                    cx="200"
                    cy="200"
                    r="59"
                    fill="none"
                    stroke="color-mix(in oklab, var(--color-accent) 20%, white)"
                    stroke-width="1.8"
                    filter="url(#bh-fine)"
                />

                <path
                    d="M46 206 A 154 28 0 0 0 354 206"
                    fill="none"
                    stroke="url(#bh-disk)"
                    stroke-width="26"
                    filter="url(#bh-soft)"
                />
                <path
                    d="M46 206 A 154 28 0 0 0 354 206"
                    fill="none"
                    stroke="url(#bh-core)"
                    stroke-width="7"
                    filter="url(#bh-mid)"
                />
                <path
                    d="M46 206 A 154 28 0 0 0 354 206"
                    fill="none"
                    stroke="url(#bh-core)"
                    stroke-width="3"
                    filter="url(#bh-fine)"
                    class="bh-shimmer-late"
                />

                <g mask="url(#bh-front-mask)">
                    <g class="bh-orbit">
                        <ellipse
                            cx="326"
                            cy="200"
                            rx="86"
                            ry="54"
                            fill="url(#bh-hot)"
                        />
                    </g>
                    <g class="bh-orbit-slow">
                        <ellipse
                            cx="88"
                            cy="200"
                            rx="70"
                            ry="46"
                            fill="url(#bh-hot)"
                            opacity=".65"
                        />
                    </g>
                </g>
            </svg>
        </div>
    </div>
</div>
