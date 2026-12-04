{{-- A count with its noun: "1 arquivo", "3 arquivos". No trailing newline: it sits inside sentences. --}}
@props(['n', 'one', 'many'])
{{ $n }} {{ $n === 1 ? $one : $many }}