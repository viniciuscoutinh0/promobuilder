@php($assessment = $this->assessment)
<div class="mx-auto flex h-full max-w-3xl flex-col p-6 lg:p-8">
    <div class="mb-6">
        <flux:heading size="xl" level="1">Aprender IA</flux:heading>
        <flux:text class="mt-1">Responda algumas perguntas sobre como você usa IA. No fim, recebe o seu nível e vídeos para começar no PromoBuilder.</flux:text>
    </div>

    <div class="min-h-0 flex-1 space-y-4 overflow-y-auto overscroll-contain" x-data="chatScroll" x-on:scroll="onScroll">
        @forelse ($this->messages as $message)
            <div wire:key="assessment-message-{{ $message->id }}" @class(['flex', 'justify-end' => $message->role === \App\Enums\MessageRole::User])>
                @if ($message->role === \App\Enums\MessageRole::User)
                    <div class="max-w-[85%] rounded-2xl bg-zinc-100 px-4 py-2 text-sm whitespace-pre-line wrap-anywhere text-zinc-800 dark:bg-zinc-700 dark:text-zinc-100">{{ $message->content }}</div>
                @elseif ($message->isLost())
                    <div class="w-[85%]">
                        <flux:callout variant="danger" icon="exclamation-triangle" heading="Não consegui preparar a próxima pergunta.">
                            @if ($retryable && $loop->last)
                                <x-slot name="actions">
                                    <flux:button size="sm" icon="arrow-path" wire:click="retry">Tentar de novo</flux:button>
                                </x-slot>
                            @endif
                        </flux:callout>
                    </div>
                @elseif (! $message->status->isFinal())
                    {{-- The agent's reaction streams here; the wait shows in the turn card below. --}}
                    <p wire:key="assessment-running-{{ $message->id }}" class="max-w-[85%] text-sm whitespace-pre-line text-zinc-700 empty:hidden dark:text-zinc-200"
                        wire:ignore x-data="streamText" x-effect="sync($wire.liveMessageId === {{ $message->id }} ? $wire.liveContent : '')"></p>
                @elseif (trim($message->content) !== '')
                    <div wire:key="assessment-answer-{{ $message->id }}" class="max-w-[85%]">
                        <x-chat.markdown :text="$message->content" />
                    </div>
                @endif
            </div>
        @empty
            <div class="py-12 text-center">
                <flux:heading>Vamos começar?</flux:heading>
                <flux:text class="mt-1">São poucas perguntas, e não há resposta errada.</flux:text>
                <flux:button variant="primary" icon="academic-cap" class="mt-4" wire:click="start">Começar a avaliação</flux:button>
            </div>
        @endforelse

        @if ($assessment?->isFinished())
            <flux:card class="space-y-3" wire:key="assessment-result-{{ $assessment->id }}">
                @if ($assessment->level !== null)
                    <div class="flex items-center gap-2">
                        <flux:heading size="lg">Seu nível</flux:heading>
                        <flux:badge :color="$assessment->level->color()">{{ $assessment->level->label() }}</flux:badge>
                    </div>
                    <flux:text>{{ $assessment->reason }}</flux:text>
                    @if ($assessment->videos)
                        <flux:heading class="pt-2">Vídeos para você</flux:heading>
                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach ($assessment->videos as $recommendation)
                                @php($video = $recommendation->video)
                                <a wire:key="video-{{ $video->id }}" href="{{ $video->url() }}" target="_blank" rel="noopener noreferrer"
                                    class="group block overflow-hidden rounded-lg border border-zinc-200 hover:border-zinc-300 dark:border-zinc-700 dark:hover:border-zinc-600">
                                    @if ($video->thumbnailUrl)
                                        <img src="{{ $video->thumbnailUrl }}" alt="" loading="lazy" class="aspect-video w-full object-cover" />
                                    @endif
                                    <div class="space-y-1 p-3">
                                        <div class="line-clamp-2 text-sm font-medium text-zinc-800 group-hover:underline dark:text-zinc-100">{{ $video->title }}</div>
                                        <flux:text size="sm">{{ $video->channel }}</flux:text>
                                        <flux:text size="sm" class="pt-1"><span class="font-medium">No PromoBuilder:</span> {{ $recommendation->tip }}</flux:text>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    @else
                        <flux:callout variant="warning" icon="exclamation-triangle" heading="Desta vez não houve vídeos para recomendar. Refaça a avaliação mais tarde para recebê-los." />
                    @endif
                @else
                    <flux:heading size="lg">A avaliação terminou sem um resultado</flux:heading>
                    <flux:text>Faça de novo para receber o seu nível e os vídeos.</flux:text>
                @endif
                <flux:button size="sm" icon="arrow-path" wire:click="start">Refazer a avaliação</flux:button>
            </flux:card>
        @endif
    </div>

    {{-- The person's turn and the agent's share one card: the beam runs around it while the agent prepares
         the next question (libraries-dev wait rule), and the options take its place. --}}
    @if ($running)
        <div class="t-beam mt-4 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-800" data-beam-active wire:key="assessment-turn-{{ $running->id }}">
            <x-chat.thinking :message="$running" label="Preparando a pergunta" live="Preparando a pergunta" />
        </div>
    @elseif ($this->question)
        <div class="t-enter mt-4 space-y-2 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-800" wire:key="assessment-options-{{ $this->question->id }}">
            @foreach ($this->question->options ?? [] as $index => $option)
                <flux:button class="w-full justify-start! text-start whitespace-normal" wire:click="choose({{ $index }})" wire:key="option-{{ $index }}">{{ $option }}</flux:button>
            @endforeach
            <form wire:submit="send">
                <flux:input.group>
                    <flux:input wire:model="prompt" placeholder="Outra resposta…" aria-label="Outra resposta" />
                    <flux:button type="submit" icon="paper-airplane" aria-label="Enviar" />
                </flux:input.group>
                <flux:error name="prompt" />
            </form>
        </div>
    @endif
</div>
