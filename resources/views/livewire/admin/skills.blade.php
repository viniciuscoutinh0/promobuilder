@use('App\Ai\Skills\SkillPackageLimits')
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

    {{-- Laws of UX: three tabs chunk a long form (Chunking, Cognitive Load); the actions stay pinned at the
         bottom (Fitts's Law); importing is the main path for a new skill and a small action when editing
         (Serial Position, Hick's Law); a tab with an error is marked, so nothing fails out of sight (Peak-End). --}}
    <flux:modal name="skill-form" flyout class="w-full max-w-2xl">
        <form wire:submit="save" class="flex min-h-full flex-col gap-5">
            <div class="flex items-start justify-between gap-4 pe-8">
                <div>
                    <flux:heading size="lg">{{ $form->skill ? 'Editar habilidade' : 'Nova habilidade' }}</flux:heading>
                    <flux:text class="mt-1">{{ $form->skill ? $form->title : 'Importe um .zip com SKILL.md ou preencha os campos.' }}</flux:text>
                </div>
                @if ($form->skill)
                    <flux:button size="sm" variant="ghost" icon="arrow-up-tray" x-on:click="$refs.skillZip.click()">Substituir por .zip</flux:button>
                @endif
            </div>

            <div class="space-y-2">
                @if ($form->skill)
                    <input type="file" accept=".zip" class="hidden" x-ref="skillZip" wire:model="package" />
                @else
                    <flux:file-upload wire:model="package" label="Importar .zip" label:sr-only accept=".zip">
                        <flux:file-upload.dropzone heading="Solte o .zip da habilidade ou clique para escolher"
                            text="SKILL.md com name e description, e references/ opcional. Até {{ SkillPackageLimits::MAX_PACKAGE_KB / 1024 }} MB. Os campos são preenchidos para você revisar." inline with-progress />
                    </flux:file-upload>
                @endif
                <div wire:loading wire:target="package" class="text-sm" role="status">
                    <span class="t-think"><span class="t-think-sizer" aria-hidden="true">Lendo o .zip…</span><span class="t-think-text" data-text="Lendo o .zip…">Lendo o .zip…</span></span>
                </div>
                <flux:error name="package" />
                @if ($ignoredFiles !== [])
                    <flux:callout icon="information-circle" color="amber" heading="Arquivos deixados de fora"
                        text="Só entram referências como {{ SkillPackageLimits::REFERENCE_PATH_FORMAT }}: {{ implode(', ', $ignoredFiles) }}" />
                @endif
            </div>

            <flux:tab.group class="flex-1">
                <flux:tabs size="sm">
                    <flux:tab name="general" icon:variant="mini" icon="adjustments-horizontal">
                        Geral
                        {{-- Every form field outside the other two tabs lives here. --}}
                        @if (collect($errors->keys())->contains(fn ($key) => str_starts_with($key, 'form.') && ! str_starts_with($key, 'form.body') && ! str_starts_with($key, 'form.references')))
                            <span class="size-1.5 rounded-full bg-red-500" aria-label="com erro"></span>
                        @endif
                    </flux:tab>
                    <flux:tab name="instructions" icon:variant="mini" icon="document-text">
                        Instruções
                        @error('form.body')
                            <span class="size-1.5 rounded-full bg-red-500" aria-label="com erro"></span>
                        @enderror
                    </flux:tab>
                    <flux:tab name="references" icon:variant="mini" icon="paper-clip">
                        Referências
                        <flux:badge size="sm" class="ms-1">{{ count($form->references) }}</flux:badge>
                        @if ($errors->has('form.references') || collect($errors->keys())->contains(fn ($key) => str_starts_with($key, 'form.references.')))
                            <span class="size-1.5 rounded-full bg-red-500" aria-label="com erro"></span>
                        @endif
                    </flux:tab>
                </flux:tabs>

                <flux:tab.panel name="general" class="space-y-5">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="form.title" label="Título" placeholder="Tom de voz" description:trailing="Como aparece para as pessoas." />
                        <flux:input wire:model="form.name" label="Nome" placeholder="tom-de-voz" class:input="font-mono"
                            description:trailing="Usado pelo agente. Minúsculas, números e hífens." />
                    </div>
                    <flux:textarea wire:model="form.description" label="Descrição" rows="5" resize="vertical"
                        description="O agente lê a descrição para decidir quando carregar. Diga para que serve e quando usar." />
                    <flux:pillbox wire:model="form.group_ids" multiple searchable label="Visível para" placeholder="Todos"
                        description:trailing="Sem grupo, todos podem usar. Com grupos, só os membros deles.">
                        @foreach ($this->groups as $group)
                            <flux:pillbox.option :value="$group->id">{{ $group->name }}</flux:pillbox.option>
                        @endforeach
                    </flux:pillbox>
                    <flux:switch wire:model="form.is_active" label="Ativa" description="Desativada, some do seletor e dos projetos, sem perder onde estava ativada." align="left" />
                </flux:tab.panel>

                <flux:tab.panel name="instructions">
                    <flux:textarea wire:model="form.body" label="SKILL.md" label:sr-only rows="22" resize="vertical" class="font-mono text-sm"
                        description="Instruções em markdown que o agente segue quando a habilidade é usada. Até {{ SkillPackageLimits::kilobytes(SkillPackageLimits::MAX_BODY_BYTES) }} KB." />
                </flux:tab.panel>

                <flux:tab.panel name="references" class="space-y-3">
                    <div class="flex items-center justify-between gap-4">
                        <flux:text size="sm">Lidas pelo agente só quando precisa. Até {{ SkillPackageLimits::MAX_REFERENCES }}, com {{ SkillPackageLimits::kilobytes(SkillPackageLimits::MAX_REFERENCE_BYTES) }} KB cada.</flux:text>
                        <flux:button size="sm" icon="plus" wire:click="addReference">Adicionar</flux:button>
                    </div>
                    <flux:error name="form.references" />

                    @if ($form->references === [])
                        <div class="rounded-lg border border-dashed border-zinc-200 py-8 text-center dark:border-white/10">
                            <flux:text>Nenhuma referência. Use para material longo que o agente só precisa às vezes.</flux:text>
                        </div>
                    @else
                        <flux:accordion transition>
                            @foreach ($form->references as $index => $reference)
                                <flux:accordion.item wire:key="reference-{{ $index }}" :expanded="$errors->has('form.references.'.$index.'.path') || $errors->has('form.references.'.$index.'.content') || $reference['content'] === ''">
                                    <flux:accordion.heading>
                                        <span class="font-mono text-sm">{{ $reference['path'] }}</span>
                                        <span class="ms-2 text-xs font-normal text-zinc-500">{{ \Illuminate\Support\Number::fileSize(strlen($reference['content'])) }}</span>
                                    </flux:accordion.heading>
                                    <flux:accordion.content class="space-y-2 pt-2">
                                        <div class="flex items-start gap-2">
                                            <flux:input wire:model="form.references.{{ $index }}.path" size="sm" class:input="font-mono" class="flex-1" aria-label="Caminho da referência" />
                                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeReference({{ $index }})" aria-label="Remover {{ $reference['path'] }}" />
                                        </div>
                                        <flux:error name="form.references.{{ $index }}.path" />
                                        <flux:textarea wire:model="form.references.{{ $index }}.content" rows="10" resize="vertical" class="font-mono text-xs" aria-label="Conteúdo de {{ $reference['path'] }}" />
                                        <flux:error name="form.references.{{ $index }}.content" />
                                    </flux:accordion.content>
                                </flux:accordion.item>
                            @endforeach
                        </flux:accordion>
                    @endif
                </flux:tab.panel>
            </flux:tab.group>

            {{-- The flyout scrolls itself with p-8: the bar reaches its edges and sticks at the bottom of the padding. --}}
            <div class="sticky -bottom-8 z-10 -mx-8 -mb-8 flex items-center justify-end gap-2 border-t border-zinc-200 bg-white px-8 py-4 dark:border-zinc-700 dark:bg-zinc-800">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Salvar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
