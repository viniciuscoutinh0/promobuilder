<x-mail::message>
# A rotina falhou

A rotina **{{ $routine }}** de **{{ $markdownProjectName }}** não terminou. O que ela gravou antes da falha ficou no banco do app.

**Motivo:** {{ $markdownReason }}

Você recebe no máximo um aviso por dia de cada rotina.

<x-mail::button :url="$url">
Ver as rotinas
</x-mail::button>
</x-mail::message>
