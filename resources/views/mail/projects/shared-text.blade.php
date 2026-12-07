{{-- Plain text: no HTML escaping, the names stay as typed. --}}
@if ($invitation)
{!! $sharedBy->name !!} convidou você para o projeto {!! $project->name !!}.

Entre no PromoBuilder com a sua conta da empresa para começar. O projeto já vai estar lá.
@else
{!! $sharedBy->name !!} compartilhou o projeto {!! $project->name !!}.

O projeto já aparece na sua lista no PromoBuilder.
@endif

Seu papel: {!! $role->label() !!}. {!! $role->description() !!}

Abrir o projeto: {!! $url !!}
