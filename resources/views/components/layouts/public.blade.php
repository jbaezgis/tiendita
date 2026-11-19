<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
        <meta name="theme-color" content="#2e3180">
    </head>
    <body data-tienda class="min-h-svh bg-zinc-50 font-sans text-zinc-900 antialiased">
        <flux:toast position="top end" />

        {{ $slot }}

        @fluxScripts
    </body>
</html>
