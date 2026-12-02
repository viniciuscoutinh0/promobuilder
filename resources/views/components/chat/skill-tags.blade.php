{{-- Catalog skills tagged on the request being written (ADR 0008), above the composer like the attachments. --}}
@props(['skills'])

@if ($skills->isNotEmpty())
    <div {{ $attributes->class('mb-2 flex flex-wrap gap-1.5') }} data-skill-tags>
        @foreach ($skills as $skill)
            <flux:badge size="sm" color="accent" icon="sparkles" icon:variant="micro" class="t-enter" wire:key="skill-tag-{{ $skill->id }}">
                <span class="max-w-40 truncate">{{ $skill->title }}</span>
                <flux:badge.close wire:click="untagSkill({{ $skill->id }})" aria-label="Tirar a habilidade {{ $skill->title }} do pedido" />
            </flux:badge>
        @endforeach
    </div>
@endif
