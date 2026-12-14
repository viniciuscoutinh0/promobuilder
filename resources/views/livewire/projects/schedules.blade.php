@use('App\Enums\DeckFrequency')
@use('App\Models\DeckSchedule')

<div class="h-full overflow-y-auto p-4">
    <div class="mx-auto max-w-3xl space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="space-y-1">
                <flux:heading size="lg" level="2">Agendamento</flux:heading>
                <flux:text>A apresentação publicada chega por e-mail, em .pptx ou PDF, com o link do deck ao vivo.</flux:text>
            </div>
            <flux:button variant="primary" icon="plus" wire:click="create">Novo agendamento</flux:button>
        </div>

        <flux:callout icon="eye" color="amber" heading="Todos recebem os dados como você os vê.">
            <flux:callout.text>Cada entrega gera um arquivo só, com o acesso de quem salvou o agendamento, e manda o mesmo arquivo para todos os destinatários.</flux:callout.text>
        </flux:callout>

        @unless ($this->published)
            <flux:callout icon="information-circle" heading="O deck ainda não foi publicado.">
                <flux:callout.text>As entregas usam sempre a versão publicada. Enquanto não houver uma, nenhuma entrega sai e o histórico diz por quê.</flux:callout.text>
            </flux:callout>
        @endunless

        @forelse ($this->schedules as $schedule)
            <flux:card body="inset" variant="soft" wire:key="schedule-{{ $schedule->id }}">
                <flux:card.header class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 space-y-1">
                        <flux:card.heading>{{ $schedule->summary() }}</flux:card.heading>
                        <flux:card.subheading>
                            {{ $schedule->formats->map(fn ($format) => $format->label())->implode(' e ') }}
                            · com o acesso de {{ $schedule->owner?->name ?? 'ninguém (salve de novo)' }}
                            · próxima em {{ $schedule->next_run_at->setTimezone(DeckSchedule::TIMEZONE)->format('d/m H:i') }}
                        </flux:card.subheading>
                        <div class="flex flex-wrap gap-1 pt-1">
                            @foreach ($schedule->users as $user)
                                <flux:badge size="sm" wire:key="schedule-{{ $schedule->id }}-user-{{ $user->id }}">{{ $user->name }}</flux:badge>
                            @endforeach
                            @foreach ($schedule->groups as $group)
                                <flux:badge size="sm" icon="user-group" wire:key="schedule-{{ $schedule->id }}-group-{{ $group->id }}">{{ $group->name }}</flux:badge>
                            @endforeach
                        </div>
                    </div>
                    <div class="flex gap-1">
                        <flux:button size="sm" icon="paper-airplane" wire:click="resend({{ $schedule->id }})">Enviar agora</flux:button>
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $schedule->id }})" tooltip="Editar" aria-label="Editar agendamento" />
                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete({{ $schedule->id }})" wire:confirm="Excluir este agendamento? As entregas já feitas saem do histórico." tooltip="Excluir" aria-label="Excluir agendamento" />
                    </div>
                </flux:card.header>
                <flux:card.body>
                    <flux:table bleed>
                        <flux:table.columns>
                            <flux:table.column>Entrega</flux:table.column>
                            <flux:table.column>Situação</flux:table.column>
                            <flux:table.column>Detalhe</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @forelse ($schedule->deliveries as $delivery)
                                <flux:table.row :key="'delivery-'.$delivery->id">
                                    <flux:table.cell class="whitespace-nowrap">
                                        {{ $delivery->created_at->setTimezone(DeckSchedule::TIMEZONE)->format('d/m H:i') }}
                                        @if ($delivery->requested_by)
                                            <flux:text size="sm" inline>· à mão</flux:text>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell><flux:badge size="sm" :color="$delivery->status->color()">{{ $delivery->status->label() }}</flux:badge></flux:table.cell>
                                    <flux:table.cell class="whitespace-normal">
                                        @if ($delivery->failure)
                                            {{ $delivery->failure }}
                                        @elseif ($delivery->sentCount() > 0)
                                            {{ $delivery->sentCount() === 1 ? '1 destinatário' : $delivery->sentCount().' destinatários' }}
                                        @endif
                                    </flux:table.cell>
                                </flux:table.row>
                            @empty
                                <flux:table.row>
                                    <flux:table.cell colspan="3" class="text-center text-zinc-500">Nenhuma entrega ainda. A primeira sai na próxima data.</flux:table.cell>
                                </flux:table.row>
                            @endforelse
                        </flux:table.rows>
                    </flux:table>
                </flux:card.body>
            </flux:card>
        @empty
            <x-empty-state icon="calendar-days" heading="Nenhum agendamento ainda" text="Crie um para o deck publicado chegar por e-mail todo dia, toda semana ou todo mês." />
        @endforelse
    </div>

    <flux:modal name="deck-schedule" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? 'Editar agendamento' : 'Novo agendamento' }}</flux:heading>

            <flux:radio.group wire:model.live="frequency" variant="segmented" label="Frequência">
                @foreach ($frequencies as $option)
                    <flux:radio :value="$option->value" :label="$option->label()" />
                @endforeach
            </flux:radio.group>

            <div class="grid grid-cols-2 gap-4">
                @if ($frequency === DeckFrequency::Weekly->value)
                    <flux:select variant="listbox" wire:model="weekday" label="Dia da semana">
                        @foreach (DeckSchedule::WEEKDAYS as $value => $label)
                            <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @elseif ($frequency === DeckFrequency::Monthly->value)
                    <flux:select variant="listbox" wire:model="monthDay" label="Dia do mês" description="Até o dia {{ DeckSchedule::LAST_MONTH_DAY }}, que todo mês tem.">
                        @foreach (range(1, DeckSchedule::LAST_MONTH_DAY) as $day)
                            <flux:select.option :value="$day">{{ $day }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
                <flux:input type="time" wire:model="time" label="Hora (Brasília)" />
            </div>

            <flux:pillbox wire:model="userIds" multiple searchable label="Pessoas" placeholder="Quem abre o deck publicado">
                @foreach ($this->audienceUsers as $user)
                    <flux:pillbox.option :value="$user->id" wire:key="audience-user-{{ $user->id }}">{{ $user->name }}</flux:pillbox.option>
                @endforeach
            </flux:pillbox>
            @foreach ($errors->get('userIds.*') as $messages)
                <flux:error :message="$messages[0]" />
            @endforeach

            <flux:pillbox wire:model="groupIds" multiple searchable label="Grupos" placeholder="Grupos com acesso ao deck">
                @foreach ($this->audienceGroups as $group)
                    <flux:pillbox.option :value="$group->id" wire:key="audience-group-{{ $group->id }}">{{ $group->name }}</flux:pillbox.option>
                @endforeach
            </flux:pillbox>
            @foreach ($errors->get('groupIds.*') as $messages)
                <flux:error :message="$messages[0]" />
            @endforeach

            <flux:checkbox.group wire:model="formats" label="Arquivos">
                @foreach ($exportFormats as $format)
                    <flux:checkbox :value="$format->value" :label="$format->label()" :description="$format->description()" />
                @endforeach
            </flux:checkbox.group>

            <flux:text size="sm">Ao salvar, as entregas passam a sair com o seu acesso.</flux:text>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Salvar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
