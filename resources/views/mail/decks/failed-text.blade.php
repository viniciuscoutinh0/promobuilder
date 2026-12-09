{{-- Plain text: no HTML escaping, names and reasons stay as written. --}}
A entrega não saiu.

A entrega agendada de {!! $projectName !!} falhou duas vezes. {!! $sentCount > 0 ? "Só {$sentCount} destinatário(s) receberam antes da falha." : 'Ninguém recebeu a apresentação.' !!}

Motivo: {!! $reason !!}

Ver o agendamento: {!! $url !!}
