{{-- The Arquivos tab (docs/design.md, "Arquivos do projeto"): files the agent can read, import or copy into the app. --}}
<div class="flex h-full min-h-0 flex-col gap-4 overflow-y-auto p-4"
    @if ($this->files->contains(fn ($file) => $file->status->isProcessing())) wire:poll.2s @endif>
    @if ($this->canEdit)
        {{-- Files above the size limit are refused in the browser (resources/js/uploads.js). --}}
        <div x-data="uploadGuard({{ config('promobuilder.files.max_file_kb') * 1024 }})" x-on:change.capture="guard($event)">
            <flux:file-upload wire:model="uploads" multiple label="Enviar arquivos" label:sr-only>
                <flux:file-upload.dropzone
                    heading="Solte arquivos aqui ou clique para escolher"
                    text="Excel, Word, PowerPoint, PDF ou imagens, até {{ (int) (config('promobuilder.files.max_file_kb') / 1024) }} MB cada." with-progress inline />
            </flux:file-upload>
        </div>
        <flux:error name="uploads.*" />
        <flux:text size="sm" class="flex items-center gap-1.5">
            <flux:icon.shield-exclamation variant="micro" class="shrink-0" />
            O agente envia o conteúdo dos arquivos ao modelo de IA. Não envie dados pessoais de clientes.
        </flux:text>
    @endif

    @if ($this->files->isEmpty())
        <div class="py-10 text-center">
            <flux:heading>Nenhum arquivo ainda</flux:heading>
            <flux:text class="mt-1">Planilhas, briefings, apresentações e imagens que o agente pode usar no app.</flux:text>
        </div>
    @else
        <div class="space-y-2">
            @foreach ($this->files as $file)
                <flux:file-item wire:key="file-{{ $file->id }}-{{ $file->status->value }}" :heading="$file->name" :icon="$file->kind->icon()"
                    :text="$file->status === \App\Enums\ProjectFileStatus::Failed
                        ? 'Não foi possível ler este arquivo. Apague e envie de novo, ou em outro formato.'
                        : collect([$file->summary ?? $file->kind->label(), \Illuminate\Support\Number::fileSize($file->size)])->implode(' · ')">
                    <x-slot name="actions">
                        @unless ($file->status->isReady())
                            <flux:badge size="sm" :color="$file->status->color()">{{ $file->status->label() }}</flux:badge>
                        @endunless
                        <flux:button size="sm" variant="subtle" square :href="route('projects.files.download', [$project, $file])" aria-label="Baixar {{ $file->name }}">
                            <flux:icon.arrow-down-tray variant="mini" class="size-4" />
                        </flux:button>
                        @if ($this->canEdit)
                            <flux:button size="sm" variant="subtle" square wire:click="delete({{ $file->id }})"
                                wire:confirm="Apagar {{ $file->name }}? O que já foi copiado para o app continua no código." aria-label="Apagar {{ $file->name }}">
                                <flux:icon.trash variant="mini" class="size-4" />
                            </flux:button>
                        @endif
                    </x-slot>
                </flux:file-item>
            @endforeach
        </div>
    @endif
</div>
