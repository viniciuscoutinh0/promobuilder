{{-- A count with its noun: "1 arquivo", "3 arquivos". No trailing newline: it sits inside sentences. --}}
@props(['n', 'one', 'many'])
{{ \Illuminate\Support\Number::format($n, locale: app()->getLocale()) }} {{ $n === 1 ? $one : $many }}