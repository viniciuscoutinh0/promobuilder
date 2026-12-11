{{-- The AI assessment, in a flyout opened from the sidebar (Aprender IA and the invitation). One step
     at a time: the intro, the current question, or the result; earlier answers stay out of the way. --}}
<flux:modal name="ai-assessment" variant="flyout" class="w-full max-w-lg" @close="close">
    @if ($open)
        @php($assessment = $this->assessment)
        {{-- Full height: the answer area sits at the bottom, where a reply goes in a chat. --}}
        <div class="flex min-h-[calc(100dvh-4rem)] flex-col gap-6">
            <div>
                <flux:heading size="lg">Aprender IA</flux:heading>
                @if ($assessment?->isFinished() === false)
                    {{-- Progress: the agent usually concludes well before the limit. --}}
                    <div class="mt-3 space-y-1.5">
                        <flux:text size="sm">Pergunta {{ $step }} de até {{ \App\Models\AiAssessment::MAX_USER_MESSAGES }}</flux:text>
                        <flux:progress :value="$step" :max="\App\Models\AiAssessment::MAX_USER_MESSAGES" />
                    </div>
                @endif
            </div>

            @if ($assessment === null || ($assessment->isFinished() && $assessment->level === null))
                <div class="space-y-4">
                    @if ($assessment === null)
                        <flux:text>Responda algumas perguntas sobre como você usa IA. No fim, recebe o seu nível e vídeos para começar no PromoBuilder.</flux:text>
                    @else
                        <flux:callout icon="information-circle" heading="A última avaliação terminou sem um resultado." text="Faça de novo para receber o seu nível e os vídeos." />
                    @endif
                    <ul class="space-y-2 text-sm text-zinc-600 dark:text-zinc-300">
                        <li class="flex items-center gap-2"><flux:icon.clock variant="mini" class="text-zinc-400" /> Cerca de 2 minutos, uma pergunta por vez</li>
                        <li class="flex items-center gap-2"><flux:icon.cursor-arrow-rays variant="mini" class="text-zinc-400" /> Clique numa opção ou responda com suas palavras</li>
                        <li class="flex items-center gap-2"><flux:icon.check-circle variant="mini" class="text-zinc-400" /> Não há resposta errada</li>
                        @if (! auth()->user()->aiAssessments()->whereNotNull('level')->exists())
                            <li class="flex items-center gap-2"><flux:icon.gift variant="mini" class="text-zinc-400" /> {{ Number::format(\App\Models\AiAssessment::REWARD_NAKANOS, locale: 'pt_BR') }} nakanos de presente ao concluir</li>
                        @endif
                    </ul>
                    <flux:button variant="primary" icon="academic-cap" class="w-full" wire:click="start">Começar a avaliação</flux:button>
                </div>
            @elseif ($assessment->isFinished())
                <div class="space-y-5" wire:key="assessment-result-{{ $assessment->id }}">
                    <div class="t-enter space-y-2">
                        <flux:text size="sm">Seu nível em IA</flux:text>
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:badge size="lg" :color="$assessment->level->color()">{{ $assessment->level->label() }}</flux:badge>
                            @if ($assessment->earnedReward())
                                <flux:badge size="lg" color="amber" icon="gift">+{{ Number::format(\App\Models\AiAssessment::REWARD_NAKANOS, locale: 'pt_BR') }} nakanos</flux:badge>
                            @endif
                        </div>
                        <flux:text>{{ $assessment->reason }}</flux:text>
                    </div>

                    @if ($assessment->videos)
                        <div class="space-y-3">
                            <flux:heading>Vídeos para você</flux:heading>
                            @foreach ($assessment->videos as $recommendation)
                                @php($video = $recommendation->video)
                                <a wire:key="video-{{ $video->id }}" href="{{ $video->url() }}" target="_blank" rel="noopener noreferrer"
                                    class="group flex gap-3 rounded-lg border border-zinc-200 p-2 hover:border-zinc-300 dark:border-zinc-700 dark:hover:border-zinc-600">
                                    @if ($video->thumbnailUrl)
                                        <img src="{{ $video->thumbnailUrl }}" alt="" loading="lazy" class="aspect-video w-32 shrink-0 rounded object-cover" />
                                    @endif
                                    <div class="min-w-0 space-y-1">
                                        <div class="line-clamp-2 text-sm font-medium text-zinc-800 group-hover:underline dark:text-zinc-100">{{ $video->title }}</div>
                                        <flux:text size="sm">{{ $video->channel }}</flux:text>
                                        <flux:text size="sm"><span class="font-medium">No PromoBuilder:</span> {{ $recommendation->tip }}</flux:text>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    @else
                        <flux:callout variant="warning" icon="exclamation-triangle" heading="Desta vez não houve vídeos para recomendar. Refaça a avaliação mais tarde para recebê-los." />
                    @endif

                    <flux:button size="sm" variant="subtle" icon="arrow-path" wire:click="start">Refazer a avaliação</flux:button>
                </div>
            @elseif ($turn?->isLost())
                <flux:callout variant="danger" icon="exclamation-triangle" heading="Não consegui preparar a próxima pergunta.">
                    @if ($retryable)
                        <x-slot name="actions">
                            <flux:button size="sm" icon="arrow-path" wire:click="retry">Tentar de novo</flux:button>
                        </x-slot>
                    @endif
                </flux:callout>
            @elseif ($turn !== null && ! $turn->status->isFinal())
                {{-- The agent's reaction streams in; the beam runs around the card from 3 s (libraries-dev wait rule). --}}
                <div class="flex flex-1 flex-col gap-3" wire:key="assessment-running-{{ $turn->id }}">
                    <p class="text-sm whitespace-pre-line text-zinc-700 empty:hidden dark:text-zinc-200"
                        wire:ignore x-data="streamText" x-effect="sync($wire.liveMessageId === {{ $turn->id }} ? $wire.liveContent : '')"></p>
                    <div class="t-beam mt-auto rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-800" data-beam-active>
                        <x-chat.thinking :message="$turn" label="Preparando a pergunta" live="Preparando a pergunta" />
                    </div>
                </div>
            @elseif ($this->question)
                <div class="t-enter flex flex-1 flex-col gap-4" wire:key="assessment-question-{{ $this->question->id }}">
                    <div class="text-base">
                        <x-chat.markdown :text="$this->question->content" />
                    </div>
                    <div class="mt-auto space-y-4">
                    @if ($this->question->options)
                        <div class="space-y-2" role="group" aria-label="Opções de resposta">
                            @foreach ($this->question->options as $index => $option)
                                <flux:button class="h-auto! w-full justify-start! py-2.5! text-start whitespace-normal! wrap-anywhere" wire:click="choose({{ $index }})" wire:key="option-{{ $index }}">{{ $option }}</flux:button>
                            @endforeach
                        </div>
                    @endif
                    <form wire:submit="send">
                        <flux:input.group>
                            <flux:input wire:model="prompt" :placeholder="$this->question->options ? 'Ou responda com suas palavras…' : 'Sua resposta…'" aria-label="Sua resposta" />
                            <flux:button type="submit" icon="paper-airplane" aria-label="Enviar" />
                        </flux:input.group>
                        <flux:error name="prompt" />
                    </form>
                    </div>
                </div>
            @endif
        </div>
    @endif
</flux:modal>
