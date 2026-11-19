<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
        <meta name="theme-color" content="#2e3180">
    </head>
    <body data-tienda class="min-h-svh bg-gradient-to-b from-brand-50 to-white antialiased">
        <div class="flex min-h-svh flex-col items-center justify-center gap-6 px-4 py-10 sm:p-10">
            <div class="flex w-full max-w-sm flex-col gap-6">
                <a href="{{ route('home') }}" class="flex justify-center" wire:navigate>
                    <img src="{{ asset('images/logo-tiendita.png') }}" alt="{{ config('app.name', 'Tiendita') }}" class="h-10 w-auto" />
                </a>

                <div class="flex flex-col gap-6 rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm sm:p-8">
                    {{ $slot }}
                </div>

                <p class="text-center text-sm text-zinc-500">
                    ¿Problemas para entrar?
                    <a href="https://wa.me/18294522055" target="_blank" rel="noopener" class="font-semibold text-green-700 hover:text-green-800">Escríbenos por WhatsApp</a>
                </p>
            </div>
        </div>
        @fluxScripts
    </body>
</html>
