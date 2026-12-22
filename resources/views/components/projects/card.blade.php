{{-- docs/design.md, "Layout inspirado no Lovable". Same shape as the trail's video card: the photo inset
     in a raised card, then when it changed and whether it is published, the name, and a footer with who
     works on it and its kind. The photo is taken after each successful build; until the first one, or
     when the newest build failed, the project's initial on a color of its own. --}}
@props(['project', 'photo' => null, 'canCreate' => false])

@php
    $tones = [
        'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300',
        'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300',
        'bg-sky-100 text-sky-700 dark:bg-sky-500/20 dark:text-sky-300',
        'bg-violet-100 text-violet-700 dark:bg-violet-500/20 dark:text-violet-300',
        'bg-teal-100 text-teal-700 dark:bg-teal-500/20 dark:text-teal-300',
        'bg-orange-100 text-orange-700 dark:bg-orange-500/20 dark:text-orange-300',
        'bg-indigo-100 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300',
        'bg-lime-100 text-lime-700 dark:bg-lime-500/20 dark:text-lime-300',
    ];
    $tone = $tones[$project->id % count($tones)];
    $owned = $project->owner_id === auth()->id();
    // Owner or editor, from the members the list already loaded: @can would query each card.
    $offersDeck = $canCreate && $project->kind === App\Enums\ProjectKind::App && ($owned || $project->members->firstWhere('user_id', auth()->id())?->role->canEdit());
    // The owner first, then the members in the order they joined.
    $people = $project->members->pluck('user')->prepend($project->owner);
@endphp

<div {{ $attributes->class('group/card relative') }}>
    <a href="{{ route('projects.show', $project) }}" wire:navigate class="t-press group flex h-full flex-col rounded-xl panel-edge bg-white p-2 shadow-xs transition-[border-color,box-shadow] duration-(--duration-quick) ease-[ease] hover:border-zinc-300 hover:shadow-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent dark:bg-zinc-900/40 dark:hover:border-zinc-600">
        <div data-project-thumbnail @class(['relative flex aspect-[16/10] items-center justify-center overflow-hidden rounded-lg', $tone])>
            <span class="text-5xl font-semibold tracking-tight opacity-80" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($project->name), 0, 1)) }}</span>
            @if ($photo !== null)
                {{-- Over the initial; a photo that does not load leaves, and the initial shows. Plain onerror: it may fire before Alpine starts. --}}
                <img src="{{ route('projects.thumbnail', $project) }}?v={{ $photo }}" alt="" loading="lazy" decoding="async" onerror="this.remove()" class="absolute inset-0 size-full object-cover object-top transition-transform duration-300 group-hover:scale-[1.03] motion-reduce:transition-none">
            @endif
        </div>
        <div class="flex flex-1 flex-col px-1.5 pt-3 pb-1">
            <p class="flex min-w-0 items-center gap-1.5 text-xs text-zinc-500 dark:text-zinc-400">
                <span class="truncate">Editado {{ $project->updated_at->diffForHumans() }}</span>
                @if ($project->published_version_id !== null)
                    <span aria-hidden="true">·</span>
                    <span class="inline-flex shrink-0 items-center gap-1 font-medium text-emerald-700 dark:text-emerald-400"><span class="size-1.5 rounded-full bg-current"></span>Publicado</span>
                @endif
            </p>
            <p class="mt-1 truncate text-sm font-medium text-zinc-900 dark:text-white" title="{{ $project->name }}">{{ $project->name }}</p>
            <flux:separator variant="subtle" class="my-3" />
            <div class="mt-auto flex items-center justify-between gap-3">
                {{-- The group's ring separates stacked avatars; in dark it must be the card's own surface (zinc-900/40 over the zinc-800 page), not Flux's zinc-900, or it shows as a dark halo. --}}
                <flux:avatar.group class="dark:**:ring-[color-mix(in_oklab,var(--color-zinc-900)_40%,var(--color-zinc-800))]!">
                    @foreach ($people->take(3) as $person)
                        <flux:avatar size="xs" circle tooltip :name="$person->name" :initials="$person->initials" />
                    @endforeach
                    @if ($people->count() > 3)
                        <flux:avatar size="xs" circle tooltip="{{ $people->slice(3)->pluck('name')->join(', ') }}">+{{ $people->count() - 3 }}</flux:avatar>
                    @endif
                </flux:avatar.group>
                <span class="flex items-center gap-1 text-xs text-zinc-500 dark:text-zinc-400" data-project-kind="{{ $project->kind->value }}">
                    <flux:icon :icon="$project->kind->icon()" variant="micro" />
                    {{ $project->kind->label() }}
                </span>
            </div>
        </div>
    </a>
    {{-- Beside the link, never inside it: a menu in a link would open the project on every click. --}}
    @if ($offersDeck || $owned)
        {{-- With a mouse it shows on hover, on focus or while its menu is open, so twenty cards do not carry twenty buttons; with any touch screen (a touch laptop too) it always shows. --}}
        <div class="absolute top-4 right-4 transition-opacity duration-(--duration-quick) ease-[ease] pointer-fine:opacity-0 pointer-fine:group-hover/card:opacity-100 pointer-fine:focus-within:opacity-100 pointer-fine:has-data-open:opacity-100 any-pointer-coarse:opacity-100">
            <flux:dropdown position="bottom" align="end">
                {{-- Solid, never translucent: it sits on the photo, which may be light or dark in either theme. --}}
                <flux:button size="sm" variant="outline" icon="ellipsis-horizontal" class="shadow-sm" aria-label="Ações de {{ $project->name }}" />
                <flux:menu>
                    @if ($offersDeck)
                        <flux:menu.item :icon="App\Enums\ProjectKind::Deck->icon()" :href="route('projects.create', ['from' => $project->public_id])" wire:navigate>Criar apresentação a partir deste app</flux:menu.item>
                    @endif
                    @if ($owned)
                        @if ($offersDeck)
                            <flux:menu.separator />
                        @endif
                        <x-projects.delete-item :project="$project" wire:click="delete({{ $project->id }})" />
                    @endif
                </flux:menu>
            </flux:dropdown>
        </div>
    @endif
</div>
