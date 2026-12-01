<x-layouts.guest title="Entrar">
    <div class="flex min-h-screen items-center justify-center bg-zinc-50 px-4 dark:bg-zinc-900">
        <flux:card class="w-full max-w-sm space-y-6 text-center">
            <div class="space-y-2">
                <flux:heading size="xl">PromoBuilder</flux:heading>
                <flux:text>Crie aplicações conversando com a IA.</flux:text>
            </div>

            @if (session('error'))
                <flux:callout variant="danger" icon="exclamation-triangle" :heading="session('error')" />
            @endif

            <flux:button variant="primary" class="w-full" :href="route('auth.microsoft.redirect')">
                Entrar com Microsoft
            </flux:button>
        </flux:card>
    </div>
</x-layouts.guest>
