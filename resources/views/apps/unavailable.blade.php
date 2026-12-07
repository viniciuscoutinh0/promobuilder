<x-layouts.guest :title="$heading">
    <div class="flex min-h-screen items-center justify-center bg-zinc-50 px-4 dark:bg-zinc-900">
        <flux:card body="inset" variant="soft" class="w-full max-w-sm text-center">
            <flux:card.header>
                <flux:card.heading size="lg">{{ $heading }}</flux:card.heading>
            </flux:card.header>
            <flux:card.body class="space-y-4">
                <flux:text>{{ $message }}</flux:text>
                <flux:button variant="ghost" :href="route('projects.index')">Ir para o PromoBuilder</flux:button>
            </flux:card.body>
        </flux:card>
    </div>
</x-layouts.guest>
