<x-mail::message>
# {{ $markdownProjectName }}

A apresentação de {{ $date }} está anexada. Os dados são de quando o arquivo foi gerado, como **{{ $markdownOwnerName }}** os vê.

<x-mail::button :url="$url">
Abrir a apresentação ao vivo
</x-mail::button>

Você recebe esta apresentação porque está num agendamento dela. Para sair, fale com quem cuida do deck.
</x-mail::message>
