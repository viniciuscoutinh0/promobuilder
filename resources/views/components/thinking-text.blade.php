{{-- A line that shimmers while something runs (transitions.css `t-think`; resources/js/motion.js reads
     the .t-think-sizer and .t-think-text classes). --}}
@props(['text'])

<span {{ $attributes->class('t-think') }}>
    <span class="t-think-sizer" aria-hidden="true">{{ $text }}</span>
    <span class="t-think-text" data-text="{{ $text }}">{{ $text }}</span>
</span>
