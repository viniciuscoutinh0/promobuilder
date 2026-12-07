<div>
    <flux:tooltip content="Compartilhar">
        <flux:button size="sm" variant="ghost" icon="user-plus" aria-label="Compartilhar" wire:click="open" />
    </flux:tooltip>

    <flux:modal name="project-members" class="w-full max-w-lg">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Compartilhar projeto</flux:heading>
                <flux:text class="mt-1">Quem abre o app publicado é escolhido em Publicar.</flux:text>
            </div>

            @if ($this->canManage)
                <form wire:submit="share" class="flex flex-col gap-2 sm:flex-row sm:items-end">
                    <div class="min-w-0 flex-1">
                        <flux:select variant="listbox" searchable wire:model="userId" label="Pessoa" placeholder="Escolha a pessoa">
                            @foreach ($this->candidates as $candidate)
                                <flux:select.option :value="$candidate->id" wire:key="candidate-{{ $candidate->id }}">{{ $candidate->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                    <flux:select variant="listbox" wire:model="role" label="Papel" class="sm:w-40!">
                        @foreach ($roles as $option)
                            <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:button type="submit" variant="primary">Adicionar</flux:button>
                </form>
                <flux:error name="userId" />
                <flux:error name="role" />

                <form wire:submit="invite" class="space-y-2">
                    <div>
                        <flux:label for="invite-email">Convidar por e-mail</flux:label>
                        <flux:text size="sm" class="mt-1">Para quem ainda não entrou no PromoBuilder: recebe um e-mail e entra com a conta da empresa.</flux:text>
                    </div>
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <flux:input id="invite-email" type="email" wire:model="inviteEmail" placeholder="nome@promofarma.com.br" class="min-w-0 flex-1" />
                        <flux:select variant="listbox" wire:model="inviteRole" aria-label="Papel do convite" class="sm:w-40!">
                            @foreach ($roles as $option)
                                <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:button type="submit" icon="envelope" icon:variant="mini">Convidar</flux:button>
                    </div>
                    <flux:error name="inviteEmail" />
                </form>
            @endif

            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                <li class="flex items-center gap-3 py-2">
                    <flux:avatar size="sm" circle :name="$project->owner->name" :initials="$project->owner->initials" />
                    <div class="min-w-0 flex-1">
                        <flux:text class="truncate font-medium text-zinc-800! dark:text-white!" title="{{ $project->owner->name }}">{{ $project->owner->name }}</flux:text>
                        <flux:text class="truncate text-xs" title="{{ $project->owner->email }}">{{ $project->owner->email }}</flux:text>
                    </div>
                    <flux:badge size="sm" color="zinc">{{ App\Enums\ProjectRole::Owner->label() }}</flux:badge>
                </li>

                @foreach ($this->members as $member)
                    <li class="flex items-center gap-3 py-2" wire:key="member-{{ $member->id }}">
                        <flux:avatar size="sm" circle :name="$member->user->name" :initials="$member->user->initials" />
                        <div class="min-w-0 flex-1">
                            <flux:text class="truncate font-medium text-zinc-800! dark:text-white!" title="{{ $member->user->name }}">{{ $member->user->name }}</flux:text>
                            <flux:text class="truncate text-xs" title="{{ $member->user->email }}">{{ $member->user->email }}</flux:text>
                        </div>

                        @if ($this->canManage)
                            <flux:dropdown position="bottom" align="end">
                                <flux:button size="sm" variant="ghost" icon:trailing="chevron-down" class="shrink-0">{{ $member->role->label() }}</flux:button>
                                <flux:menu>
                                    @foreach ($roles as $option)
                                        <flux:menu.item wire:click="changeRole({{ $member->id }}, '{{ $option->value }}')" :disabled="$option === $member->role">
                                            <div>
                                                <div>{{ $option->label() }}</div>
                                                <div class="text-xs text-zinc-500">{{ $option->description() }}</div>
                                            </div>
                                        </flux:menu.item>
                                    @endforeach
                                    <flux:menu.separator />
                                    <flux:menu.item variant="danger" icon="trash"
                                        wire:click="remove({{ $member->id }})"
                                        wire:confirm="Remover {{ $member->user->name }} do projeto?">Remover</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        @else
                            <flux:badge size="sm" color="zinc">{{ $member->role->label() }}</flux:badge>
                        @endif
                    </li>
                @endforeach

                @foreach ($this->invitations as $invitation)
                    <li class="flex items-center gap-3 py-2" wire:key="invitation-{{ $invitation->id }}">
                        <flux:avatar size="sm" circle icon="envelope" icon:variant="mini" />
                        <div class="min-w-0 flex-1">
                            <flux:text class="truncate font-medium text-zinc-800! dark:text-white!" title="{{ $invitation->email }}">{{ $invitation->email }}</flux:text>
                            <flux:badge size="sm" color="amber" class="mt-0.5">Convite pendente</flux:badge>
                        </div>

                        @if ($this->canManage)
                            <flux:dropdown position="bottom" align="end">
                                <flux:button size="sm" variant="ghost" icon:trailing="chevron-down" class="shrink-0">{{ $invitation->role->label() }}</flux:button>
                                <flux:menu>
                                    @foreach ($roles as $option)
                                        <flux:menu.item wire:click="changeInvitationRole({{ $invitation->id }}, '{{ $option->value }}')" :disabled="$option === $invitation->role">
                                            <div>
                                                <div>{{ $option->label() }}</div>
                                                <div class="text-xs text-zinc-500">{{ $option->description() }}</div>
                                            </div>
                                        </flux:menu.item>
                                    @endforeach
                                    <flux:menu.separator />
                                    <flux:menu.item icon="arrow-path" icon:variant="mini" wire:click="resendInvitation({{ $invitation->id }})">Reenviar convite</flux:menu.item>
                                    <flux:menu.item variant="danger" icon="trash"
                                        wire:click="cancelInvitation({{ $invitation->id }})"
                                        wire:confirm="Cancelar o convite para {{ $invitation->email }}?">Cancelar convite</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        @else
                            <flux:badge size="sm" color="zinc">{{ $invitation->role->label() }}</flux:badge>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if ($this->members->isEmpty() && $this->invitations->isEmpty())
                <flux:text class="text-sm">Ainda não compartilhado com ninguém.</flux:text>
            @endif

            @unless ($this->canManage)
                <flux:text class="text-sm">{{ App\Livewire\Projects\Members::ONLY_OWNER }}</flux:text>
            @endunless
        </div>
    </flux:modal>
</div>
