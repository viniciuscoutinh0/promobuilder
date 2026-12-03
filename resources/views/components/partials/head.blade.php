 <head>
     <meta charset="utf-8">
     <meta name="viewport" content="width=device-width, initial-scale=1.0">

     <title>
         {{ $title ?? config('app.name') }}
     </title>

     {{-- Promofarma cross on the accent tile; source art in public/brand/cruz. --}}
     <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="16x16 32x32 48x48">
     <link rel="icon" type="image/png" href="{{ asset('brand/favicon/favicon-32x32.png') }}" sizes="32x32">
     <link rel="icon" type="image/png" href="{{ asset('brand/favicon/favicon-192x192.png') }}" sizes="192x192">
     <link rel="apple-touch-icon" href="{{ asset('brand/favicon/apple-touch-icon-180x180.png') }}">

     @fonts

     @vite(['resources/css/app.css', 'resources/js/app.js'])

     @livewireStyles

     @fluxAppearance

     @stack('styles')
 </head>
