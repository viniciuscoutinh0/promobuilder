@props(['amount'])

<span {{ $attributes->class(['font-medium tabular-nums', 'text-green-600 dark:text-green-400' => $amount > 0, 'text-zinc-500' => $amount <= 0]) }}>{{ $amount > 0 ? '+' : '' }}{{ \Illuminate\Support\Number::format($amount, locale: app()->getLocale()) }}</span>
