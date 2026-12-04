{{-- The Arquivos tab (docs/design.md, "Arquivos do projeto"): files the agent can read, import or copy into the app. --}}
<div class="flex h-full min-h-0 flex-col gap-4 overflow-y-auto p-4"
    @if ($this->files->contains(fn ($file) => $file->status->isProcessing())) wire:poll.2s @endif>
    @if ($this->canEdit)
        {{-- The dropzone and the notice about what happens to the files read as one block. --}}
        <div class="space-y-2">
            <x-files.upload-guard>
                <flux:file-upload wire:model="uploads" multiple label="Enviar arquivos" label:sr-only accept="{{ \App\Enums\FileKind::acceptAttribute() }}">
                    <flux:file-upload.dropzone
                        heading="Solte arquivos aqui ou clique para escolher"
                        text="{{ \App\Enums\FileKind::acceptedFormats() }}, até {{ (int) (config('promobuilder.files.max_file_kb') / 1024) }} MB cada." with-progress inline />
                </flux:file-upload>
            </x-files.upload-guard>
            <flux:error name="uploads.*" />
            <x-files.privacy-notice class="px-1" />
        </div>
    @endif

    <section class="space-y-3">
        <div>
            <flux:heading>Arquivos do projeto</flux:heading>
            <flux:text size="sm">{{ $this->files->count() }} {{ $this->files->count() === 1 ? 'arquivo' : 'arquivos' }} que o agente pode ler, importar ou copiar para o app</flux:text>
        </div>

        @if ($this->files->isEmpty())
            <div class="rounded-lg border border-dashed border-zinc-200 py-8 text-center dark:border-white/10">
                <flux:icon.document-arrow-up variant="solid" class="mx-auto size-8 text-zinc-300 dark:text-zinc-600" />
                <flux:heading class="mt-2">Nenhum arquivo ainda</flux:heading>
                <flux:text class="mt-1">Planilhas, briefings, apresentações e imagens que o agente pode usar no app.</flux:text>
            </div>
        @else
            <flux:item.group>
                @foreach ($this->files as $file)
                    <flux:item wire:key="file-{{ $file->id }}-{{ $file->status->value }}">
                        <flux:item.media>
                            <flux:avatar size="sm" :icon="$file->kind->icon()" />
                        </flux:item.media>
                        <flux:item.heading level="3" class="truncate">{{ $file->name }}</flux:item.heading>
                        <flux:item.subheading>
                            {{ $file->status->isFailed()
                                ? 'Não foi possível ler este arquivo. Apague e envie de novo, ou em outro formato.'
                                : collect([$file->summary ?? $file->kind->label(), \Illuminate\Support\Number::fileSize($file->size)])->implode(' · ') }}
                        </flux:item.subheading>
                        <flux:item.actions>
                            @unless ($file->status->isReady())
                                <flux:badge size="sm" :color="$file->status->color()">{{ $file->status->label() }}</flux:badge>
                            @endunless
                            <flux:dropdown align="end">
                                <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Ações de {{ $file->name }}" />
                                <flux:menu>
                                    <flux:menu.item icon="arrow-down-tray" :href="route('projects.files.download', [$project, $file])">Baixar</flux:menu.item>
                                    @if ($this->canEdit)
                                        <flux:menu.separator />
                                        <flux:menu.item icon="trash" variant="danger" wire:click="delete({{ $file->id }})"
                                            wire:confirm="Apagar {{ $file->name }}? O que já foi copiado para o app continua no código.">Apagar</flux:menu.item>
                                    @endif
                                </flux:menu>
                            </flux:dropdown>
                        </flux:item.actions>
                    </flux:item>
                @endforeach
            </flux:item.group>
        @endif
    </section>
</div>
