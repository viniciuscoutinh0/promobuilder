{{-- Actions under an agent answer: copy, listen, rate, retry. Copy and listen run in the browser;
     rating and retry need edit rights. --}}
@props(['message', 'canEdit' => false, 'vote' => null, 'canRetry' => false])

@php($up = $vote === \App\Enums\FeedbackRating::Up)
@php($down = $vote === \App\Enums\FeedbackRating::Down)

<div class="flex items-center gap-0.5 text-zinc-400" x-data="answerActions(@js($message->content))">
    <flux:tooltip content="Copiar">
        <flux:button size="xs" variant="subtle" square aria-label="Copiar resposta" x-on:click="copy()">
            <flux:icon.document-duplicate variant="mini" class="size-4" x-show="! copied" />
            <flux:icon.check variant="mini" class="size-4 text-green-600 dark:text-green-400" x-show="copied" x-cloak />
        </flux:button>
    </flux:tooltip>
    <flux:tooltip content="Ouvir">
        <flux:button size="xs" variant="subtle" square aria-label="Ouvir resposta" x-bind:aria-pressed="speaking" x-on:click="toggleSpeech()">
            <flux:icon.speaker-wave variant="mini" class="size-4" x-show="! speaking" />
            <flux:icon.stop variant="mini" class="size-4" x-show="speaking" x-cloak />
        </flux:button>
    </flux:tooltip>
    @if ($canEdit)
        <flux:tooltip content="Resposta boa">
            <flux:button size="xs" square :variant="$up ? 'filled' : 'subtle'" icon="hand-thumb-up" icon:variant="mini"
                wire:click="rate({{ $message->id }}, 'up')" aria-label="Resposta boa" aria-pressed="{{ $up ? 'true' : 'false' }}" />
        </flux:tooltip>
        <flux:tooltip content="Resposta ruim">
            <flux:button size="xs" square :variant="$down ? 'filled' : 'subtle'" icon="hand-thumb-down" icon:variant="mini"
                wire:click="rate({{ $message->id }}, 'down')" aria-label="Resposta ruim" aria-pressed="{{ $down ? 'true' : 'false' }}" />
        </flux:tooltip>
        @if ($canRetry)
            <flux:tooltip content="Refazer o pedido">
                <flux:button size="xs" variant="subtle" square icon="arrow-path" icon:variant="mini" aria-label="Refazer"
                    wire:click="retry({{ $message->id }})" />
            </flux:tooltip>
        @endif
    @endif
</div>
