<div class="grid h-full min-h-0 grid-cols-[220px_1fr]" x-data="codeEditor($wire)">
    <nav class="min-h-0 overflow-y-auto border-e border-zinc-200 bg-white py-2 text-xs dark:border-zinc-700 dark:bg-zinc-800" aria-label="Arquivos">
        @foreach ($this->files as $file)
            <button type="button" wire:key="file-{{ md5($file) }}" wire:click="open(@js($file))"
                @class([
                    'block w-full truncate px-3 py-1 text-start font-mono hover:bg-zinc-100 dark:hover:bg-zinc-700',
                    'bg-zinc-100 font-semibold text-zinc-900 dark:bg-zinc-700 dark:text-white' => $path === $file,
                    'text-zinc-600 dark:text-zinc-300' => $path !== $file,
                ]) title="{{ $file }}">{{ $file }}</button>
        @endforeach
    </nav>

    <div class="flex min-h-0 flex-col bg-white dark:bg-zinc-900">
        <div class="flex items-center justify-between gap-2 border-b border-zinc-200 px-3 py-2 dark:border-zinc-700">
            <flux:text size="sm" class="truncate font-mono" x-text="path ?? 'Escolha um arquivo'"></flux:text>
            <div class="flex items-center gap-2">
                <flux:badge size="sm" color="zinc" x-show="readOnly" x-cloak>Somente leitura</flux:badge>
                <flux:badge size="sm" color="amber" x-show="dirty" x-cloak>Não salvo</flux:badge>
                @if ($this->canEdit)
                    <flux:button size="sm" variant="primary" icon="check" x-bind:disabled="! dirty || readOnly" x-on:click="save()">Salvar</flux:button>
                @endif
            </div>
        </div>
        <div class="min-h-0 flex-1" wire:ignore x-ref="editor"></div>
    </div>
</div>
