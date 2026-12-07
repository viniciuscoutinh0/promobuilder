{{-- Plain text: no HTML escaping, the names stay as typed. --}}
{!! $headline !!}.

{!! $intro !!}

Seu papel: {!! $role->label() !!}. {!! $role->description() !!}

Abrir o projeto: {!! $url !!}
