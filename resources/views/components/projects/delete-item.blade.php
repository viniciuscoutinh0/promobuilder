{{-- The delete entry of a project's menus; the caller passes its wire:click. --}}
@props(['project'])

<flux:menu.item icon="trash" variant="danger" :attributes="$attributes"
    wire:confirm="Excluir {{ $project->name }}? O projeto some para todos, e o que estiver publicado sai do ar.">Excluir projeto</flux:menu.item>
