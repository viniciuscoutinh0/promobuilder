{{-- Shown wherever files are picked: their contents go to the AI model (docs/design.md, "Arquivos do projeto"). --}}
<flux:text size="sm" {{ $attributes->class('flex items-center gap-1.5') }}>
    <flux:icon.shield-exclamation variant="micro" class="shrink-0" />
    O conteúdo dos arquivos vai ao modelo de IA. Não envie dados pessoais de clientes.
</flux:text>
