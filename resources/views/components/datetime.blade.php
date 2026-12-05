{{-- A moment as people here read it: the app's timezone, d/m/Y H:i. No trailing newline: it sits inside text. --}}
@props(['value'])
{{ $value?->timezone(config('app.timezone'))->format('d/m/Y H:i') ?? '—' }}