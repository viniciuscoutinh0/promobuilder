{{-- What the agent is doing, while an answer runs (docs/design.md, "Movimento e ícones"): an answer is
     always a long wait, so the dot loader and the line's shimmer show at once, and the line swaps softly
     at each activity.
     The line is client-owned after the first render; Alpine follows the live activity. --}}
@props(['message', 'label', 'live'])

<div class="flex min-w-0 items-center gap-2 text-zinc-500 dark:text-zinc-400" style="--wait-indicator: 0s" role="status">
    <span class="t-matrix" aria-hidden="true">
        @for ($dot = 0; $dot < 16; $dot++)
            <i style="--d: {{ ($dot % 4) * 120 }}"></i>
        @endfor
    </span>
    <span class="t-think" wire:ignore x-data="thinkingLine"
        x-effect="show(($wire.liveMessageId === {{ $message->id }} && $wire.liveActivity ? $wire.liveActivity : @js($live)) + '…')">
        <span class="t-think-sizer" aria-hidden="true">{{ $label }}…</span>
        <span class="t-think-text" data-text="{{ $label }}…">{{ $label }}…</span>
    </span>
</div>
