<x-mail::message>
# O provedor de e-mail dos apps está falhando

{{ $summary }} Falhas em vários apps ao mesmo tempo costumam ser do provedor, não dos apps.

**Provedor em uso:** {{ $markdownProvider }}

@if ($lastError !== '')
**Último erro:** {{ $markdownLastError }}
@endif

Teste o provedor no painel e, se preciso, coloque outro em uso. Os donos dos projetos recebem um aviso próprio.

<x-mail::button :url="$url">
Abrir E-mail dos apps
</x-mail::button>
</x-mail::message>
