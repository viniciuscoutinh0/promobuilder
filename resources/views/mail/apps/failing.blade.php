<x-mail::message>
# {{ $summary }}

O app **{{ $markdownProjectName }}** tentou enviar e o provedor recusou, mesmo depois de novas tentativas. Quem devia receber não recebeu.

@if ($templates)
**Modelos:** {{ implode(', ', $templates) }}
@endif

@if ($lastError !== '')
**Último erro:** {{ $markdownLastError }}
@endif

Se o erro fala do destinatário ou do conteúdo, peça a correção ao agente. Se fala de conexão ou autenticação, a administração já pode estar resolvendo.

<x-mail::button :url="$url">
Ver os envios
</x-mail::button>
</x-mail::message>
