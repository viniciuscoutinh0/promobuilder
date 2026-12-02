{{-- Shown wherever files are picked: their contents go to the AI model (docs/design.md, "Arquivos do projeto"). --}}
<flux:text size="sm" {{ $attributes->class('flex items-center gap-1.5') }}>
    <flux:icon.shield-exclamation variant="micro" class="shrink-0" />
    {{ __('File contents go to the AI model. Do not send customers\' personal data.') }}
</flux:text>
