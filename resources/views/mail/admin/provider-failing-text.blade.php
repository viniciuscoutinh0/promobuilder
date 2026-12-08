{{-- Plain text: no HTML escaping, names and errors stay as written. --}}
O provedor de e-mail dos apps está falhando.

{!! $summary !!} Falhas em vários apps ao mesmo tempo costumam ser do provedor, não dos apps.

Provedor em uso: {!! $provider !!}
@if ($lastError !== '')

Último erro: {!! $lastError !!}
@endif

Teste o provedor no painel e, se preciso, coloque outro em uso. Os donos dos projetos recebem um aviso próprio.

Abrir E-mail dos apps: {!! $url !!}
