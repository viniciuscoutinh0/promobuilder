{{-- Agent text as markdown (GitHub flavored). Model output is untrusted: raw HTML is stripped and
     javascript:/data: links are dropped before anything reaches the page. --}}
@props(['text'])

<div {{ $attributes->class('chat-markdown text-sm text-zinc-700 dark:text-zinc-200') }}>
    {!! \Illuminate\Support\Str::markdown((string) $text, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
</div>
