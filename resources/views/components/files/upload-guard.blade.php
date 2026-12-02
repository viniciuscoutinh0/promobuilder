{{-- Wraps a Livewire file field (plain input or flux:file-upload): files above the size limit are
     refused in the browser and each file uploads in its own request (resources/js/uploads.js).
     `paste` names the property that images pasted with Ctrl+V upload to. Off, it is a plain div. --}}
@props(['enabled' => true, 'paste' => null])

<div @if ($enabled) x-data="uploadGuard({{ (int) config('promobuilder.files.max_file_kb') * 1024 }})" x-on:change.capture="guard($event)"
    @if ($paste !== null) x-on:paste="paste($event, @js($paste))" @endif @endif {{ $attributes }}>
    {{ $slot }}
</div>
