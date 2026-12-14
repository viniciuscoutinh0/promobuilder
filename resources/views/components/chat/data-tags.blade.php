{{-- Free company data tagged on the new project screen: added to the project once it is created. --}}
@props(['sources'])

@if ($sources !== [])
    <div {{ $attributes->class('mb-2 flex flex-wrap gap-1.5') }} data-data-tags>
        @foreach ($sources as $option)
            <flux:badge size="sm" color="green" icon="circle-stack" icon:variant="micro" class="t-enter" wire:key="data-tag-{{ $option->key() }}">
                <span class="max-w-40 truncate">{{ $option->source->label }}</span>
                <flux:badge.close wire:click="tagDataSource('{{ $option->kind->value }}', {{ $option->source->id }})" aria-label="Tirar {{ $option->source->label }} do projeto" />
            </flux:badge>
        @endforeach
    </div>
@endif
