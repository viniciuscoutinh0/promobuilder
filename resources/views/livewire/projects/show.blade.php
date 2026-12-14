<div class="h-full">
<div class="grid h-full min-h-0 grid-cols-1 lg:grid-cols-[minmax(320px,420px)_minmax(0,1fr)]">
    <section class="flex min-h-0 flex-col">
        <livewire:projects.header :project="$project" />
        <livewire:projects.chat :project="$project" />
    </section>

    <livewire:projects.canvas :project="$project" />
</div>
<livewire:projects.data-request />
</div>
