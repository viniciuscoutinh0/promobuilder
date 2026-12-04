{{-- A sent round of answers: each question of the round, muted, over the chosen options as chips and
     the free "Outro" answer in a dashed one. --}}
@props(['questions', 'answers'])

<flux:card body="inset" variant="soft" size="sm" class="w-full max-w-[85%] text-sm">
    <flux:card.header>
        <div class="flex items-center gap-1.5 text-xs font-medium tracking-wide text-zinc-500 uppercase dark:text-zinc-400">
            <flux:icon.check-circle variant="mini" class="size-4 shrink-0 text-green-600 dark:text-green-400" />
            Respostas
        </div>
    </flux:card.header>

    <flux:card.body>
    <dl class="space-y-3">
        @foreach ($questions as $question)
            @php($answer = $answers[$question->id] ?? new \App\Data\Chat\AnswerData([]))
            @php($chosen = $question->chosenLabels($answer))
            <div>
                <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ $question->title }}</dt>
                <dd class="mt-1 flex flex-wrap gap-1.5">
                    @foreach ($chosen as $label)
                        <span class="rounded-lg bg-zinc-100 px-2 py-0.5 font-medium text-zinc-800 dark:bg-white/10 dark:text-zinc-100">{{ $label }}</span>
                    @endforeach
                    @if ($answer->other !== null)
                        <span class="rounded-lg border border-dashed border-zinc-300 px-2 py-0.5 text-zinc-800 dark:border-white/20 dark:text-zinc-100">{{ $answer->other }}</span>
                    @endif
                    @if ($chosen === [] && $answer->other === null)
                        <span class="text-zinc-400">sem resposta</span>
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
    </flux:card.body>
</flux:card>
