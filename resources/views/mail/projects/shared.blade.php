<x-mail::message>
# {{ $markdownHeadline }}

{{ $intro }}

**Seu papel: {{ $role->label() }}.** {{ $role->description() }}

<x-mail::button :url="$url">
Abrir o projeto
</x-mail::button>
</x-mail::message>
