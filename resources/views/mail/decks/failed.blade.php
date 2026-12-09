<x-mail::message>
# A entrega não saiu

A entrega agendada de **{{ $markdownProjectName }}** falhou{{ $attempts > 1 ? " nas {$attempts} tentativas" : '' }}. {{ $sentCount > 0 ? "Só {$sentCount} destinatário(s) receberam antes da falha." : 'Ninguém recebeu a apresentação.' }}

**Motivo:** {{ $markdownReason }}

<x-mail::button :url="$url">
Ver o agendamento
</x-mail::button>
</x-mail::message>
