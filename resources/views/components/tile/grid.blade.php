{{-- The tiles of one Mais tab card: one column, two once the card is wide enough. --}}
<div class="@container p-3">
    <div {{ $attributes->class('grid grid-cols-1 gap-2 @xl:grid-cols-2') }}>{{ $slot }}</div>
</div>
