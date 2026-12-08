{{-- Plain text: no HTML escaping, names and errors stay as written. --}}
{!! $summary !!}.

O app {!! $projectName !!} tentou enviar e o provedor recusou, mesmo depois de novas tentativas. Quem devia receber não recebeu.
@if ($templates)

Modelos: {!! implode(', ', $templates) !!}
@endif
@if ($lastError !== '')

Último erro: {!! $lastError !!}
@endif

Se o erro fala do destinatário ou do conteúdo, peça a correção ao agente. Se fala de conexão ou autenticação, a administração já pode estar resolvendo.

Ver os envios: {!! $url !!}
