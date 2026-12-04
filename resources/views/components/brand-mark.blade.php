{{-- The PromoBuilder tile: the Promofarma cross on the accent. `sm` fits a sidebar or header logo, `lg` a page header. --}}
@props(['size' => 'sm'])

<span {{ $attributes->class([
    'flex items-center justify-center bg-accent text-accent-foreground',
    'size-6 rounded-md' => $size === 'sm',
    'size-8 rounded-lg' => $size === 'lg',
]) }} aria-hidden="true">
    <img src="{{ asset('brand/cruz/cruz-64x64.png') }}" alt="" @class(['size-4' => $size === 'sm', 'size-5' => $size === 'lg'])>
</span>
