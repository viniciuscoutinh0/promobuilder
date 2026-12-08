@props(['send', 'withProject' => false])

<flux:table.row :key="$send->id">
    <flux:table.cell class="whitespace-nowrap tabular-nums"><x-datetime :value="$send->created_at" /></flux:table.cell>
    @if ($withProject)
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
        @if ($send->error)
            <flux:tooltip :content="$send->error">
                <flux:badge size="sm" :color="$send->status->color()">{{ $send->status->label() }}</flux:badge>
            </flux:tooltip>
        @else
            <flux:badge size="sm" :color="$send->status->color()">{{ $send->status->label() }}</flux:badge>
        @endif
    </flux:table.cell>
</flux:table.row>
