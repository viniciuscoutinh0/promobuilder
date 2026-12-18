<div>
    <flux:button size="sm" :variant="$project->published_version_id ? 'ghost' : 'primary'" icon="globe-alt" wire:click="open">
        Publicar
    </flux:button>

    <flux:modal name="publish" class="w-full max-w-xl">
        <div class="space-y-8">
            <div class="space-y-3">
                <div>
                    <flux:heading size="lg">Publicar</flux:heading>
                    <flux:text>O app publicado serve uma versão fixa. Novas mudanças só chegam a ele na próxima publicação.</flux:text>
                </div>

                @if ($this->publishedVersion)
                    <flux:callout icon="globe-alt" color="green">
                        <flux:callout.heading>No ar com a versão {{ $this->publishedVersion->number }}</flux:callout.heading>
                        <flux:callout.text>
                            <flux:link :href="$this->appUrl" target="_blank" rel="noopener" class="wrap-anywhere">{{ $this->appUrl }}</flux:link>
                        </flux:callout.text>
                        @if ($project->kind === \App\Enums\ProjectKind::App)
                            <flux:callout.text>Dá para instalar como app no Chrome: use o ícone de instalar na barra de endereço.</flux:callout.text>
                        @endif
                    </flux:callout>
                @else
                    <flux:callout icon="cloud" color="zinc" heading="O app não está publicado." />
                @endif
            </div>

            @if ($this->canPublish)
                <div class="space-y-3">
                    @if ($this->publishableVersions->isEmpty())
                        <x-empty-state icon="rocket-launch" heading="Nada para publicar ainda" text="Nenhuma versão tem build concluído ainda." />
                    @else
                        <div class="flex items-end gap-2">
                            <div class="min-w-0 flex-1">
                            <flux:select variant="listbox" wire:model="versionId" label="Versão">
                                @foreach ($this->publishableVersions as $version)
                                    <flux:select.option :value="$version->id" wire:key="publishable-{{ $version->id }}">
                                        v{{ $version->number }} · {{ $version->summary ?? $version->source->label() }}
                                    </flux:select.option>
                                @endforeach
                            </flux:select>
                            </div>
                            <flux:button variant="primary" wire:click="publish" class="shrink-0">Publicar</flux:button>
                        </div>
                    @endif

                    @if ($this->publishedVersion)
                        <div class="flex flex-wrap gap-2">
                            @if ($this->rollbackTarget)
                                <flux:button size="sm" icon="arrow-uturn-left" wire:click="rollback"
                                    wire:confirm="Voltar a produção para a versão {{ $this->rollbackTarget->number }}?">
                                    Voltar para a v{{ $this->rollbackTarget->number }}
                                </flux:button>
                            @endif
                            <flux:button size="sm" variant="ghost" icon="cloud-arrow-down" wire:click="unpublish"
                                wire:confirm="Tirar o app do ar? Os dados de produção continuam guardados.">
                                Tirar do ar
                            </flux:button>
                        </div>
                    @endif
                </div>
            @endif

            @if ($confirming)
                <flux:callout variant="danger" icon="exclamation-triangle">
                    <flux:callout.heading>Esta publicação apaga dados de produção</flux:callout.heading>
                    <flux:callout.text>
                        As migrations abaixo removem tabelas ou colunas. Os dados delas não voltam com rollback.
                        <ul class="mt-2 list-disc ps-5 font-mono text-xs wrap-anywhere">
                            @foreach ($pendingDrops as $statement)
                                <li wire:key="drop-{{ $loop->index }}">{{ $statement }}</li>
                            @endforeach
                        </ul>
                    </flux:callout.text>
                    <x-slot name="actions">
                        <flux:button size="sm" variant="danger" wire:click="confirm">Publicar mesmo assim</flux:button>
                        <flux:button size="sm" variant="ghost" wire:click="closeConfirmation">Cancelar</flux:button>
                    </x-slot>
                </flux:callout>
            @endif

            <flux:separator />

            <form wire:submit="saveAccess" class="space-y-4">
                <div>
                    <flux:heading>Quem abre o app</flux:heading>
                    <flux:text>O dono e os editores sempre abrem.</flux:text>
                </div>

                <flux:radio.group wire:model.live="form.access" variant="cards" class="flex-col" :disabled="! $this->canManageAccess">
                    @foreach (\App\Enums\AppAccess::cases() as $access)
                        <flux:radio :value="$access->value" :icon="$access->icon()" :label="$access->label()" :description="$access->description()" />
                    @endforeach
                </flux:radio.group>
                <flux:error name="form.access" />

                @if ($form->access === \App\Enums\AppAccess::Restricted->value && $this->canManageAccess)
                    <flux:pillbox wire:model="form.user_ids" multiple searchable label="Pessoas" placeholder="Escolha as pessoas">
                        @foreach ($this->users as $user)
                            <flux:pillbox.option :value="$user->id" wire:key="app-user-{{ $user->id }}">{{ $user->name }}</flux:pillbox.option>
                        @endforeach
                    </flux:pillbox>
                    <flux:error name="form.user_ids.*" />

                    <flux:pillbox wire:model="form.group_ids" multiple searchable label="Grupos" placeholder="Escolha os grupos">
                        @foreach ($this->groups as $group)
                            <flux:pillbox.option :value="$group->id" wire:key="app-group-{{ $group->id }}">{{ $group->name }}</flux:pillbox.option>
                        @endforeach
                    </flux:pillbox>
                    <flux:error name="form.group_ids.*" />
                @endif

                @if ($this->canManageAccess)
                    <div class="flex justify-end">
                        <flux:button type="submit">Salvar acesso</flux:button>
                    </div>
                @else
                    <flux:text class="text-sm">Só o dono do projeto muda quem abre o app.</flux:text>
                @endif
            </form>
        </div>
    </flux:modal>
</div>
