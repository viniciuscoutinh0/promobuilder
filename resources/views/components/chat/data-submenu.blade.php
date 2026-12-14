{{-- "Dados da empresa ›" in a composer's + menu (ADR 0020): the groups of the Mais section, up to
     LIMIT per group. In a project (`pending` null), a free source is added right away and the rest
     opens the section. On the new project screen (`pending` = the tagged keys), a free source becomes
     a tag, added once the project exists, and the rest of a group unfolds in place. --}}
@props(['options', 'canChoose' => true, 'pending' => null])

@php
    $limit = 8;
    $new = $pending !== null;
    $groups = ['available' => 'Disponível', 'free' => 'Livre', 'restricted' => 'Requer permissão'];
    $empty = array_merge(...array_values($options)) === [];
    $openSection = "\$dispatch('project-section', { section: '".App\Enums\ProjectSection::CompanyData->value."' })";
@endphp

<flux:menu.submenu :heading="App\Livewire\Projects\DataAccess::TITLE" icon="circle-stack" keep-open>
    <div x-data="{ all: false }" class="contents">
        @unless ($canChoose)
            <flux:menu.item disabled class="whitespace-normal">{{ App\Livewire\Projects\DataAccess::ONLY_OWNER }}</flux:menu.item>
        @endunless

        @if ($empty)
            <flux:menu.item disabled>Nenhum dado liberado ainda.</flux:menu.item>
        @endif

        @foreach ($groups as $group => $heading)
            @continue($options[$group] === [])
            <flux:menu.group :heading="$heading">
                @foreach ($options[$group] as $index => $option)
                    @php
                        $type = $option->kind->value;
                        $id = $option->source->id;
                        $hidden = $index >= $limit;
                    @endphp
                    @if ($hidden && ! $new)
                        @break
                    @endif
                    <div wire:key="data-option-{{ $type }}-{{ $id }}" class="contents" @if ($hidden) x-show="all" x-cloak @endif>
                        @if ($group === 'available')
                            <flux:menu.checkbox checked disabled :suffix="$option->kind->label()"><span class="pe-4">{{ $option->source->label }}</span></flux:menu.checkbox>
                        @elseif ($group === 'free')
                            <flux:menu.checkbox :checked="$new && in_array($type.':'.$id, $pending, true)" :disabled="! $canChoose" :suffix="$option->kind->label()"
                                wire:click="{{ $new ? 'tagDataSource' : 'addDataSource' }}('{{ $type }}', {{ $id }})"><span class="pe-4">{{ $option->source->label }}</span></flux:menu.checkbox>
                        @else
                            <flux:menu.item icon="lock-closed" :disabled="! $canChoose || $option->status === App\Enums\GrantStatus::Pending"
                                :suffix="$option->status?->label() ?? 'Pedir'"
                                x-on:click="$dispatch('request-data-access', { type: '{{ $type }}', id: {{ $id }} })"><span class="pe-4">{{ $option->source->label }}</span></flux:menu.item>
                        @endif
                    </div>
                @endforeach
                @if (count($options[$group]) > $limit)
                    @if ($new)
                        <flux:menu.item icon="chevron-down" x-show="! all" x-on:click.stop="all = true">Mostrar todos ({{ count($options[$group]) }})</flux:menu.item>
                    @else
                        <flux:menu.item icon="arrow-right" x-on:click="{!! $openSection !!}">Ver todos ({{ count($options[$group]) }})…</flux:menu.item>
                    @endif
                @endif
            </flux:menu.group>
        @endforeach

        @unless ($new)
            {{-- A group already closes with its own separator; a second one drew a double line. --}}
            @if ($empty)
                <flux:menu.separator />
            @endif
            <flux:menu.item icon="cog-6-tooth" x-on:click="{!! $openSection !!}">Gerenciar dados…</flux:menu.item>
        @endunless
    </div>
</flux:menu.submenu>
