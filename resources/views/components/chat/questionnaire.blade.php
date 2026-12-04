{{-- A round of the agent's questions (docs/design.md, "Entrevista e spec"): one question per step,
     option cards with a "Recomendado" badge (never preselected), a free "Outro" answer, and the
     answers sent together on the last step. Read-only when the round is closed or the person only views. --}}
@props(['message', 'interactive' => false])

@php($questions = $message->questions ?? [])
@php($single = \App\Enums\QuestionType::Single->value)

@if (! $interactive)
    <flux:card body="inset" variant="soft" size="sm" class="w-full">
        <flux:card.header>
            <x-chat.markdown :text="$message->content" />
            @if ($message->status === \App\Enums\MessageStatus::Cancelled)
                <div class="mt-2"><flux:badge size="sm" color="zinc" icon="stop" icon:variant="micro">Entrevista cancelada</flux:badge></div>
            @endif
        </flux:card.header>
        <flux:card.body>
            <ol class="list-decimal space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-300">
                @foreach ($questions as $question)
                    <li>{{ $question->title }}</li>
                @endforeach
            </ol>
        </flux:card.body>
    </flux:card>
@else
    <div class="w-full"
        x-data="{
            questions: @js(array_map(fn (\App\Data\Chat\QuestionData $question): array => $question->toArray(), $questions)),
            hints: @js(collect(\App\Enums\QuestionType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->hint()])),
            step: 0,
            sending: false,
            answers: Object.fromEntries(@js(array_map(fn (\App\Data\Chat\QuestionData $question): string => $question->id, $questions)).map((id) => [id, { options: [], otherOn: false, other: '' }])),
            get question() { return this.questions[this.step] },
            get answer() { return this.answers[this.question.id] },
            isChosen(id) { return this.answer.options.includes(id) },
            choose(id) {
                if (this.question.type === @js($single)) {
                    this.answer.options = [id];
                    this.answer.otherOn = false;
                } else {
                    this.answer.options = this.isChosen(id) ? this.answer.options.filter((o) => o !== id) : [...this.answer.options, id];
                }
            },
            toggleOther() {
                this.answer.otherOn = ! this.answer.otherOn;
                if (this.answer.otherOn && this.question.type === @js($single)) this.answer.options = [];
                const id = this.question.id;
                if (this.answer.otherOn) this.$nextTick(() => this.$root.querySelector('[data-other=' + JSON.stringify(id) + ']')?.focus());
            },
            answered(q) {
                const a = this.answers[q.id];
                return a.options.length > 0 || (a.otherOn && a.other.trim() !== '');
            },
            get last() { return this.step === this.questions.length - 1 },
            next() { if (this.answered(this.question) && ! this.last) this.step++ },
            submit() {
                if (! this.questions.every((q) => this.answered(q)) || this.sending) return;
                this.sending = true;
                const payload = Object.fromEntries(Object.entries(this.answers).map(([id, a]) => [id, { options: a.options, other: a.otherOn ? a.other : null }]));
                $wire.answerQuestions({{ $message->id }}, payload).finally(() => this.sending = false);
            },
        }">
        <flux:card body="inset" variant="soft" size="sm">
        <flux:card.header>
            {{-- The ways out of the interview stay one click away, but apart from the answering flow. --}}
            <div class="flex items-start justify-between gap-2">
                <x-chat.markdown :text="$message->content" />
                <flux:dropdown position="bottom" align="end">
                    <flux:button size="xs" variant="subtle" square aria-label="Mais opções da entrevista" class="-me-1 -mt-0.5">
                        <flux:icon.ellipsis-horizontal variant="mini" class="size-4" />
                    </flux:button>
                    <flux:menu>
                        <flux:menu.item icon="forward" wire:click="skipQuestions({{ $message->id }})" title="O agente assume as opções recomendadas do que falta e gera o app.">Pular e gerar agora</flux:menu.item>
                        <flux:menu.separator />
                        <flux:menu.item icon="x-mark" variant="danger" wire:click="cancelInterview({{ $message->id }})"
                            wire:confirm="Cancelar a entrevista? Nada é construído e nenhuma spec é escrita.">Cancelar entrevista</flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            </div>
        </flux:card.header>
        <flux:card.body>

        <div class="t-page-slide">
        <template x-for="(q, index) in questions" :key="q.id">
            <div class="t-page space-y-2" role="group" :aria-label="q.title"
                :data-place="index < step ? 'before' : (index > step ? 'after' : 'current')" :inert="step !== index">
                <div class="space-y-1 pb-1">
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        <span x-show="questions.length > 1" x-text="'Pergunta ' + (index + 1) + ' de ' + questions.length + ' · '"></span>
                        <span x-text="hints[q.type]"></span>
                    </p>
                    <p class="font-medium text-zinc-900 dark:text-white" x-text="q.title"></p>
                </div>

                <template x-for="option in q.options" :key="option.id">
                    <button type="button" x-on:click="choose(option.id)"
                        class="flex w-full items-center gap-3 rounded-xl border px-3 py-2.5 text-left transition-colors duration-(--duration-quick) ease-(--ease-smooth-out)"
                        :class="isChosen(option.id) ? 'border-zinc-900 bg-zinc-50 dark:border-white dark:bg-zinc-700' : 'border-zinc-200 hover:border-zinc-300 dark:border-zinc-600 dark:hover:border-zinc-500'"
                        :aria-pressed="isChosen(option.id)">
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-2">
                                <span class="text-sm font-medium text-zinc-900 dark:text-white" x-text="option.label"></span>
                                <flux:badge size="sm" color="accent" x-show="option.recommended">Recomendado</flux:badge>
                            </span>
                            <span class="block text-sm text-zinc-500 dark:text-zinc-400" x-text="option.description"></span>
                        </span>
                        <span class="t-check flex size-5 shrink-0 items-center justify-center border" aria-hidden="true"
                            :aria-checked="isChosen(option.id)"
                            :class="[q.type === @js($single) ? 'rounded-full' : 'rounded', isChosen(option.id) ? 'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900' : 'border-zinc-300 dark:border-zinc-500']">
                            <x-chat.check-mark />
                        </span>
                    </button>
                </template>

                <div class="rounded-xl border px-3 py-2.5 transition-colors duration-(--duration-quick) ease-(--ease-smooth-out)"
                    :class="answers[q.id].otherOn ? 'border-zinc-900 bg-zinc-50 dark:border-white dark:bg-zinc-700' : 'border-zinc-200 dark:border-zinc-600'">
                    <button type="button" x-on:click="toggleOther()" class="flex w-full items-center gap-3 text-left" :aria-pressed="answers[q.id].otherOn">
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-medium text-zinc-900 dark:text-white">Outro</span>
                            <span class="block text-sm text-zinc-500 dark:text-zinc-400" x-show="! answers[q.id].otherOn">Escreva sua resposta</span>
                        </span>
                        <span class="t-check flex size-5 shrink-0 items-center justify-center border" aria-hidden="true"
                            :aria-checked="answers[q.id].otherOn"
                            :class="[q.type === @js($single) ? 'rounded-full' : 'rounded', answers[q.id].otherOn ? 'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900' : 'border-zinc-300 dark:border-zinc-500']">
                            <x-chat.check-mark />
                        </span>
                    </button>
                    <div x-show="answers[q.id].otherOn" x-collapse.duration.250ms>
                        <flux:textarea x-model="answers[q.id].other" ::data-other="q.id" rows="2" maxlength="1000" class="mt-2" placeholder="Sua resposta" aria-label="Sua resposta" />
                    </div>
                </div>
            </div>
        </template>
        </div>

        <div class="mt-4 flex items-center justify-between gap-3">
            {{-- Progress: one segment per question, filled up to the current one; answered ones can be revisited. --}}
            <div class="flex flex-1 items-center gap-1" x-show="questions.length > 1">
                <template x-for="(q, index) in questions" :key="'step-' + q.id">
                    <button type="button" class="h-5.5 max-w-10 flex-1 rounded-full bg-clip-content py-2 motion-safe:transition-colors"
                        x-on:click="if (index <= step || questions.slice(0, index).every((p) => answered(p))) step = index"
                        :class="index <= step ? 'bg-zinc-800 dark:bg-zinc-200' : 'bg-zinc-200 dark:bg-zinc-600'"
                        :aria-label="'Ir para a pergunta ' + (index + 1)" :aria-current="step === index ? 'step' : null"></button>
                </template>
            </div>
            <div class="ms-auto flex gap-2">
                <flux:button size="sm" variant="ghost" x-show="step > 0" x-on:click="step--">Anterior</flux:button>
                <flux:button size="sm" variant="primary" x-show="! last" x-bind:disabled="! answered(question)" x-on:click="next()">Próximo</flux:button>
                <flux:button size="sm" variant="primary" x-show="last" x-bind:disabled="! answered(question) || sending" x-on:click="submit()">Enviar respostas</flux:button>
            </div>
        </div>
        </flux:card.body>
        </flux:card>
    </div>
@endif
