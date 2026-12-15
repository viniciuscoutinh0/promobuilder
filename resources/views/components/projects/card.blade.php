{{-- docs/design.md, "Layout inspirado no Lovable". The thumbnail is a photo of the app taken after
     each successful build; until the first one, the project's initial on a color of its own. --}}
@props(['project', 'photo' => null])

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
@endphp

<a href="{{ route('projects.show', $project) }}" wire:navigate {{ $attributes->class('t-press group block space-y-3 rounded-xl focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-accent') }}>
    <div data-project-thumbnail @class(['relative flex aspect-[16/10] items-center justify-center overflow-hidden rounded-xl border border-zinc-200 transition-colors duration-(--duration-quick) ease-[ease] group-hover:border-zinc-400 dark:border-zinc-700 dark:group-hover:border-zinc-500', $tone])>
        <span class="text-5xl font-semibold tracking-tight opacity-80" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($project->name), 0, 1)) }}</span>
        @if ($photo !== null)
            {{-- Over the initial; a photo that does not load leaves, and the initial shows. Plain onerror: it may fire before Alpine starts. --}}
            <img src="{{ route('projects.thumbnail', $project) }}?v={{ $photo }}" alt="" loading="lazy" decoding="async" onerror="this.remove()" class="absolute inset-0 size-full object-cover object-top">
        @endif
        <span class="absolute end-2 top-2 flex size-7 items-center justify-center rounded-md bg-white/80 text-zinc-600 dark:bg-zinc-800/80 dark:text-zinc-300" title="{{ $project->kind->label() }}" data-project-kind="{{ $project->kind->value }}">
            <flux:icon :icon="$project->kind->icon()" variant="mini" />
            <span class="sr-only">{{ $project->kind->label() }}</span>
        </span>
        @if ($project->published_version_id !== null)
            <flux:badge size="sm" color="zinc" class="absolute start-2 bottom-2 bg-white! dark:bg-zinc-800!">Publicado</flux:badge>
        @endif
    </div>
    <div class="flex items-start gap-3">
        <flux:avatar size="sm" circle :name="$project->owner->name" :initials="$project->owner->initials" />
        <div class="min-w-0">
            <p class="truncate text-sm font-medium text-zinc-900 dark:text-white" title="{{ $project->name }}">{{ $project->name }}</p>
            <p class="text-sm text-zinc-500 dark:text-zinc-400">Editado {{ $project->updated_at->diffForHumans() }}</p>
        </div>
    </div>
</a>
