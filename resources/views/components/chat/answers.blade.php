{{-- A sent round of answers: each question, muted, over the chosen options as chips. Reads the
     "- Pergunta → opção; opção" lines RoundText::answers() writes. --}}
@props(['message'])

@php
    $items = collect(explode("\n", \Illuminate\Support\Str::after($message->content, "Respostas:\n")))
        ->filter(fn (string $line): bool => str_starts_with($line, '- ') && str_contains($line, ' → '))
        ->map(function (string $line): array {
            $line = mb_substr($line, 2);
            $split = mb_strrpos($line, ' → ');

            return [
                'question' => mb_substr($line, 0, $split),
                'choices' => array_values(array_filter(array_map('trim', explode(';', mb_substr($line, $split + 3))))),
            ];
        })
        ->values();
@endphp

<flux:card body="inset" variant="soft" size="sm" class="w-full max-w-[85%] text-sm">
    <flux:card.header>
        <div class="flex items-center gap-1.5 text-xs font-medium tracking-wide text-zinc-500 uppercase dark:text-zinc-400">
            <flux:icon.check-circle variant="mini" class="size-4 shrink-0 text-green-600 dark:text-green-400" />
            Respostas
        </div>
    </flux:card.header>

    <flux:card.body>
    <dl class="space-y-3">
        @foreach ($items as $item)
            <div>
                <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ $item['question'] }}</dt>
                <dd class="mt-1 flex flex-wrap gap-1.5">
                    @forelse ($item['choices'] as $choice)
                        @if (str_starts_with($choice, 'Outro: '))
                            <span class="rounded-lg border border-dashed border-zinc-300 px-2 py-0.5 text-zinc-800 dark:border-white/20 dark:text-zinc-100">{{ \Illuminate\Support\Str::after($choice, 'Outro: ') }}</span>
                        @else
                            <span class="rounded-lg bg-zinc-100 px-2 py-0.5 font-medium text-zinc-800 dark:bg-white/10 dark:text-zinc-100">{{ $choice }}</span>
                        @endif
                    @empty
                        <span class="text-zinc-400">sem resposta</span>
                    @endforelse
                </dd>
            </div>
        @endforeach
    </dl>
    </flux:card.body>
</flux:card>
