<div class="mx-auto max-w-6xl space-y-6 p-6">
    <div class="flex items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">Habilidades</flux:heading>
            <flux:text>Instruções que o agente segue quando a pessoa ativa no projeto ou escolhe na mensagem.</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">Nova habilidade</flux:button>
    </div>

    <flux:card body="inset" variant="soft">
        <flux:card.header>
            <flux:card.heading>Habilidades do catálogo</flux:card.heading>
            <flux:card.subheading>{{ $this->skills->count() }} {{ $this->skills->count() === 1 ? 'habilidade' : 'habilidades' }}</flux:card.subheading>
        </flux:card.header>
        <flux:card.body>
            <flux:table bleed>
                <flux:table.columns>
                    <flux:table.column>Habilidade</flux:table.column>
                    <flux:table.column>Visível para</flux:table.column>
                    <flux:table.column align="end">Referências</flux:table.column>
                    <flux:table.column>Atualizada</flux:table.column>
                    <flux:table.column />
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->skills as $skill)
                        <flux:table.row :key="$skill->id">
                            <flux:table.cell class="max-w-md whitespace-normal">
                                <div class="flex items-center gap-2">
                                    <span class="font-medium">{{ $skill->title }}</span>
                                    @unless ($skill->is_active)
                                        <flux:badge size="sm" color="zinc">Inativa</flux:badge>
                                    @endunless
                                </div>
                                <div class="font-mono text-xs text-zinc-500">{{ $skill->name }}</div>
                                <div class="mt-1 line-clamp-2 text-xs text-zinc-500">{{ $skill->description }}</div>
                            </flux:table.cell>
                            <flux:table.cell>{{ $skill->groups->isEmpty() ? 'Todos' : $skill->groups->pluck('name')->join(', ') }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $skill->references_count }}</flux:table.cell>
                            <flux:table.cell>
                                <div>{{ $skill->updated_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</div>
                                <div class="text-xs text-zinc-500">{{ $skill->editor?->name ?? '—' }}</div>
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Ações de {{ $skill->title }}" />
                                    <flux:menu>
                                        <flux:menu.item icon="pencil-square" wire:click="edit({{ $skill->id }})">Editar</flux:menu.item>
                                        <flux:menu.item :icon="$skill->is_active ? 'pause' : 'play'" wire:click="toggle({{ $skill->id }})">{{ $skill->is_active ? 'Desativar' : 'Ativar' }}</flux:menu.item>
                                        @unless ($skill->is_active)
                                            <flux:menu.separator />
                                            <flux:menu.item icon="trash" variant="danger" wire:click="delete({{ $skill->id }})"
                                                wire:confirm="Apagar {{ $skill->title }}? Ela sai de todos os projetos em que estava ativada.">Apagar</flux:menu.item>
                                        @endunless
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="5" class="text-center text-zinc-500">Nenhuma habilidade ainda. Importe um .zip com SKILL.md para começar.</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card.body>
    </flux:card>

    <flux:modal name="skill-form" class="w-full max-w-3xl">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $form->skill ? 'Editar habilidade' : 'Nova habilidade' }}</flux:heading>

            <div class="space-y-2">
                <flux:file-upload wire:model="package" label="Importar .zip" accept=".zip">
                    <flux:file-upload.dropzone heading="Solte o .zip da habilidade ou clique para escolher"
                        text="SKILL.md com name e description, e references/ opcional. Até 1 MB. Preenche os campos abaixo para você revisar." inline />
                </flux:file-upload>
                <flux:error name="package" />
                @if ($ignoredFiles !== [])
                    <flux:callout icon="information-circle" color="amber" heading="Arquivos deixados de fora"
                        text="Só .md e .txt dentro de references/ entram: {{ implode(', ', $ignoredFiles) }}" />
                @endif
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <flux:input wire:model="form.title" label="Título" placeholder="Tom de voz" />
                <flux:input wire:model="form.name" label="Nome" placeholder="tom-de-voz" class:input="font-mono"
                    description="Identificador usado pelo agente. Letras minúsculas, números e hífens." />
            </div>
            <flux:textarea wire:model="form.description" label="Descrição" rows="3"
                description="O agente usa a descrição para decidir quando carregar. Diga para que serve e quando usar." />
            <flux:textarea wire:model="form.body" label="Instruções (SKILL.md)" rows="10" class="font-mono text-sm" />

            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <div>
                        <flux:heading size="sm">Referências</flux:heading>
                        <flux:text size="sm">Lidas pelo agente só quando precisa. Até 20, com 50 KB cada.</flux:text>
                    </div>
                    <flux:button size="sm" variant="ghost" icon="plus" wire:click="addReference">Adicionar</flux:button>
                </div>
                @foreach ($form->references as $index => $reference)
                    <div class="space-y-2 rounded-lg border border-zinc-200 p-3 dark:border-white/10" wire:key="reference-{{ $index }}">
                        <div class="flex items-start gap-2">
                            <flux:input wire:model="form.references.{{ $index }}.path" size="sm" class:input="font-mono" class="flex-1" aria-label="Caminho da referência" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeReference({{ $index }})" aria-label="Remover {{ $reference['path'] }}" />
                        </div>
                        <flux:error name="form.references.{{ $index }}.path" />
                        <flux:textarea wire:model="form.references.{{ $index }}.content" rows="4" class="font-mono text-xs" aria-label="Conteúdo de {{ $reference['path'] }}" />
                        <flux:error name="form.references.{{ $index }}.content" />
                    </div>
                @endforeach
                <flux:error name="form.references" />
            </div>

            <flux:pillbox wire:model="form.group_ids" multiple searchable label="Visível para" placeholder="Todos"
                description="Sem grupo, todos podem usar. Com grupos, só os membros deles.">
                @foreach ($this->groups as $group)
                    <flux:pillbox.option :value="$group->id">{{ $group->name }}</flux:pillbox.option>
                @endforeach
            </flux:pillbox>

            <flux:switch wire:model="form.is_active" label="Ativa" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Salvar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
