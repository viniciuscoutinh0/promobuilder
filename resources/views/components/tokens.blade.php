@props(['n'])

<span {{ $attributes->class('tabular-nums') }}>{{ \Illuminate\Support\Number::format((int) $n, locale: app()->getLocale()) }}</span>
