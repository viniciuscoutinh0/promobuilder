<div class="grid h-full min-h-0 grid-cols-[220px_1fr]" x-data="codeEditor($wire)">
    <nav class="min-h-0 overflow-y-auto border-e border-zinc-200 bg-white py-2 text-xs dark:border-zinc-700 dark:bg-zinc-800" aria-label="Arquivos">
        @foreach ($this->folders as $folder => $files)
            <div wire:key="folder-{{ md5($folder) }}" @if ($folder !== '') data-folder="{{ $folder }}" class="mt-2" @endif>
                @if ($folder !== '')
                    <p class="flex items-center gap-1 truncate px-3 py-1 font-mono text-zinc-400 dark:text-zinc-500" title="{{ $folder }}">
                        <flux:icon.folder variant="micro" class="shrink-0" />{{ $folder }}
                    </p>
                @endif
                @foreach ($files as $file)
                    <button type="button" wire:key="file-{{ md5($file) }}" x-on:click="(! dirty || confirm('Descartar as mudanças não salvas?')) && $wire.open(@js($file))"
                        @class([
                            'block w-full truncate py-1 pe-3 text-start font-mono hover:bg-zinc-100 dark:hover:bg-zinc-700',
                            'ps-3' => $folder === '',
                            'ps-6' => $folder !== '',
                            'bg-zinc-100 font-semibold text-zinc-900 dark:bg-zinc-700 dark:text-white' => $path === $file,
                            'text-zinc-600 dark:text-zinc-300' => $path !== $file,
                        ]) title="{{ $file }}">{{ basename($file) }}</button>
                @endforeach
            </div>
        @endforeach
    </nav>

    <div class="flex min-h-0 flex-col bg-white dark:bg-zinc-900">
        <div class="flex items-center justify-between gap-2 border-b border-zinc-200 px-3 py-2 dark:border-zinc-700">
            <flux:text size="sm" class="truncate font-mono" x-text="path ?? 'Escolha um arquivo'"></flux:text>
            <div class="flex items-center gap-2">
                <flux:badge size="sm" color="zinc" x-show="readOnly" x-cloak>Somente leitura</flux:badge>
                <flux:badge size="sm" color="amber" x-show="dirty" x-cloak>Não salvo</flux:badge>
                @if ($this->canEdit)
                    <flux:button size="xs" variant="primary" icon="check" x-bind:disabled="! dirty || readOnly" x-on:click="save()">Salvar</flux:button>
                @endif
            </div>
        </div>
        <div class="min-h-0 flex-1" wire:ignore x-ref="editor"></div>
    </div>
</div>
