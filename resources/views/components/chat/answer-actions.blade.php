{{-- Actions under an agent answer: copy, rate, retry. A vote shows through the filled variant,
     its color (green or red) and aria-pressed. Every icon is a mini icon at size-4 so the
     row reads as one set. Copy runs in the browser; rating and retry need edit rights. --}}
@props(['message', 'canEdit' => false, 'vote' => null, 'canRetry' => false])

@php($up = $vote === \App\Enums\FeedbackRating::Up)
@php($down = $vote === \App\Enums\FeedbackRating::Down)

<div class="flex items-center gap-0.5 text-zinc-400" x-data="answerActions(@js($message->content))">
    <flux:tooltip content="Copiar">
        <flux:button size="xs" variant="subtle" square aria-label="Copiar resposta" x-on:click="copy()">
            {{-- Icon swap (09): the check grows in from a quarter of its size, softened by a small blur. --}}
            <span class="grid size-4 *:col-start-1 *:row-start-1">
                <flux:icon.document-duplicate variant="mini" class="size-4 motion-safe:transition-[opacity,scale,filter] motion-safe:duration-(--duration-fast) motion-safe:ease-(--ease-in-out)" x-bind:class="copied && 'opacity-0 scale-25 blur-(--blur-small)'" />
                <flux:icon.check variant="mini" class="size-4 text-green-600 motion-safe:transition-[opacity,scale,filter] motion-safe:duration-(--duration-fast) motion-safe:ease-(--ease-in-out) dark:text-green-400" x-bind:class="! copied && 'opacity-0 scale-25 blur-(--blur-small)'" />
            </span>
        </flux:button>
    </flux:tooltip>
    @if ($canEdit)
        <flux:tooltip content="Resposta boa">
            <flux:button size="xs" square :variant="$up ? 'filled' : 'subtle'" :class="$up ? 'text-green-600! dark:text-green-400!' : ''" wire:click="rate({{ $message->id }}, 'up')"
                aria-label="Resposta boa" aria-pressed="{{ $up ? 'true' : 'false' }}">
                <flux:icon.hand-thumb-up variant="mini" class="size-4" />
            </flux:button>
        </flux:tooltip>
        <flux:tooltip content="Resposta ruim">
            <flux:button size="xs" square :variant="$down ? 'filled' : 'subtle'" :class="$down ? 'text-red-600! dark:text-red-400!' : ''" wire:click="rate({{ $message->id }}, 'down')"
                aria-label="Resposta ruim" aria-pressed="{{ $down ? 'true' : 'false' }}">
                <flux:icon.hand-thumb-down variant="mini" class="size-4" />
            </flux:button>
        </flux:tooltip>
        @if ($canRetry)
            <flux:tooltip content="Refazer o pedido">
                <flux:button size="xs" variant="subtle" square wire:click="retry({{ $message->id }})" aria-label="Refazer">
                    <flux:icon.arrow-path variant="mini" class="size-4" />
                </flux:button>
            </flux:tooltip>
        @endif
    @endif
</div>
