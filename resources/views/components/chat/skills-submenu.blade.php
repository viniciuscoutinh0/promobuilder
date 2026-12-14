{{-- "Habilidades ›" in a composer's + menu (ADR 0008): the first catalog skills to tag or untag in
     place, and the picker (also "/") to search all of them with their preview. --}}
@props(['catalog', 'tagged' => []])

@php($limit = 8)

<flux:menu.submenu heading="Habilidades" icon="sparkles" keep-open>
    @forelse (array_slice($catalog, 0, $limit) as $skill)
        @php($on = in_array($skill['id'], $tagged, true))
        <flux:menu.checkbox wire:key="skill-option-{{ $skill['id'] }}" :checked="$on" wire:click="{{ $on ? 'untagSkill' : 'tagSkill' }}({{ $skill['id'] }})"><span class="pe-4">{{ $skill['title'] }}</span></flux:menu.checkbox>
    @empty
        <flux:menu.item disabled>Nenhuma habilidade no catálogo.</flux:menu.item>
    @endforelse
    <flux:menu.separator />
    <flux:menu.item icon="magnifying-glass" suffix="/" x-on:click="$dispatch('skill-picker-open')">
        <span class="pe-4">{{ count($catalog) > $limit ? 'Ver todas ('.count($catalog).')…' : 'Buscar habilidades…' }}</span>
    </flux:menu.item>
</flux:menu.submenu>
