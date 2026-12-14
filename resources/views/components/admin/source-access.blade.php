{{-- The two access flags of a dataset or named query (ADR 0020), with what the chosen pair does under them. --}}
{{-- "Uso global" follows "Requer permissão" when it changes: on, it is locked on; off, it starts off, so
     opening a source to every project is always a click of its own. --}}
<flux:fieldset x-data="{ restricted: $wire.form.is_restricted }"
    x-effect="if ($wire.form.is_restricted !== restricted) { restricted = $wire.form.is_restricted; $wire.form.is_global = restricted }">
    <flux:legend>Acesso dos projetos</flux:legend>
    <div class="grid gap-3 sm:grid-cols-2">
        <flux:checkbox variant="cards" wire:model="form.is_restricted" icon="shield-check" label="Requer permissão"
            description="Cada pessoa pede e um admin aprova." />
        <flux:checkbox variant="cards" wire:model="form.is_global" icon="globe-alt" label="Uso global"
            description="Vale em todos os projetos, sem pedir de novo." x-bind:disabled="$wire.form.is_restricted" />
    </div>
    <div class="mt-3 text-sm text-zinc-500 dark:text-zinc-400" aria-live="polite">
        @foreach (\App\Enums\SourceAccess::cases() as $access)
            <div class="flex items-start gap-2" x-cloak x-show="@js($access->value) === ($wire.form.is_restricted ? 'approval' : ($wire.form.is_global ? 'open' : 'free'))">
                <flux:badge size="sm" :color="$access->color()" class="shrink-0">{{ $access->label() }}</flux:badge>
                <span class="pt-0.5">{{ $access->description() }}</span>
            </div>
        @endforeach
    </div>
</flux:fieldset>
