@props(['value'])

{{-- An amount in US dollars. Under a cent it keeps four decimals: a single answer often costs less. --}}
@if ($value === null)
    <span {{ $attributes->class('text-zinc-400') }} title="Modelo sem preço cadastrado">—</span>
@else
    <span {{ $attributes->class('tabular-nums') }}>{{ \Illuminate\Support\Number::currency((float) $value, in: 'USD', locale: app()->getLocale(), precision: abs((float) $value) < 0.01 && (float) $value != 0.0 ? 4 : 2) }}</span>
@endif
