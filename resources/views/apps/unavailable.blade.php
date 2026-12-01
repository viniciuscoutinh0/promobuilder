<x-layouts.guest :title="$heading">
    <div class="flex min-h-screen items-center justify-center bg-zinc-50 px-4 dark:bg-zinc-900">
        <flux:card class="w-full max-w-sm space-y-4 text-center">
            <flux:heading size="xl">{{ $heading }}</flux:heading>
            <flux:text>{{ $message }}</flux:text>
            <flux:button variant="ghost" :href="route('projects.index')">Ir para o PromoBuilder</flux:button>
        </flux:card>
    </div>
</x-layouts.guest>
