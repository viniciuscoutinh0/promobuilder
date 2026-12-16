@php($everyProject = $project === null)

<flux:card body="inset" variant="soft">
    <flux:card.header>
        <flux:card.heading>{{ App\Enums\EmailSendStatus::tryFrom($status)?->label() ?? ($everyProject ? 'Envios dos apps' : 'Todos os envios') }}</flux:card.heading>
        <flux:card.subheading><x-count :n="$this->sends->total()" one="envio" many="envios" /> nos últimos {{ App\Actions\Apps\Emails\PruneEmailSends::RETENTION_DAYS }} dias. O conteúdo dos e-mails não fica guardado.</flux:card.subheading>
        <flux:card.actions class="flex gap-2">
            @if ($everyProject)
                <flux:select variant="listbox" size="sm" searchable wire:model.live="projectFilter" class="w-48" aria-label="Projeto">
                    <flux:select.option value="">Todos os projetos</flux:select.option>
                    @foreach ($this->sendingProjects as $option)
                        <flux:select.option :value="(string) $option->id">{{ $option->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            <flux:select variant="listbox" size="sm" wire:model.live="status" class="w-40" aria-label="Status">
                <flux:select.option value="">Todos</flux:select.option>
                @foreach ($statuses as $option)
                    <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </flux:card.actions>
    </flux:card.header>
    <flux:card.body>
        <flux:table bleed :paginate="$this->sends">
            <flux:table.columns>
                <flux:table.column>Quando</flux:table.column>
                @if ($everyProject)
                    <flux:table.column>Projeto</flux:table.column>
                @endif
                <flux:table.column>Modelo</flux:table.column>
                <flux:table.column>Para</flux:table.column>
                <flux:table.column>Status</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->sends as $send)
                    <flux:table.row :key="$send->id" wire:key="send-{{ $send->id }}">
                        <flux:table.cell class="whitespace-nowrap tabular-nums"><x-datetime :value="$send->created_at" /></flux:table.cell>
                        @if ($everyProject)
                            <flux:table.cell class="max-w-40 truncate">{{ $send->project?->name }}</flux:table.cell>
                        @endif
                        <flux:table.cell>
                            <span class="font-mono text-xs">{{ $send->template }}</span>
                            @if ($send->environment === App\Enums\AppEnvironment::Preview)
                                <flux:badge size="sm" class="ms-1">Preview</flux:badge>
                            @endif
                            @if ($send->attachments)
                                <flux:tooltip :content="collect($send->attachments)->pluck('filename')->implode(', ')">
                                    <flux:icon.paper-clip variant="mini" class="ms-1 inline size-4 text-zinc-500" />
                                </flux:tooltip>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="max-w-64 truncate" :title="implode(', ', $send->allRecipients())">{{ implode(', ', $send->allRecipients()) }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$send->status->color()">{{ $send->status->label() }}</flux:badge>
                            @if ($send->error)
                                <flux:text size="sm" class="mt-1 max-w-64 truncate" :title="$send->error">{{ $send->error }}</flux:text>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <x-table-empty :colspan="$everyProject ? 5 : 4" icon="paper-airplane">Nenhum envio.</x-table-empty>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card.body>
</flux:card>
