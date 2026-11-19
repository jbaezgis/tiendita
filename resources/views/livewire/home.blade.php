<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;

new #[Layout('components.layouts.public')] class extends Component {
    //
}; ?>

@php
    $whatsappUrl = 'https://wa.me/18294522055';
    $storeUrl = auth()->check() ? route('public.orders') : route('login');
@endphp

<div class="flex min-h-svh flex-col bg-white">
    {{-- Header --}}
    <header class="mx-auto flex w-full max-w-6xl items-center justify-between px-4 py-4 sm:px-6 lg:px-8">
        <a href="{{ route('home') }}" class="shrink-0">
            <img src="{{ asset('images/logo-tiendita.png') }}" alt="Tiendita ValoraBrands" class="h-8 w-auto sm:h-10" />
        </a>

        @auth
            <flux:button href="{{ route('public.orders') }}" size="sm" variant="primary" icon-trailing="arrow-right">
                Ir a la tienda
            </flux:button>
        @else
            <flux:button href="{{ route('login') }}" size="sm" variant="ghost" icon-trailing="arrow-right">
                Acceder
            </flux:button>
        @endauth
    </header>

    {{-- Hero --}}
    <section class="relative isolate overflow-hidden">
        <div aria-hidden="true" class="absolute inset-0 -z-10 bg-gradient-to-b from-brand-50 via-white to-white"></div>
        <div aria-hidden="true" class="absolute -top-24 left-1/2 -z-10 h-72 w-72 -translate-x-1/2 rounded-full bg-brand-200/50 blur-3xl sm:h-96 sm:w-96"></div>

        <div class="mx-auto max-w-3xl px-4 pt-10 pb-14 text-center sm:px-6 sm:pt-20 sm:pb-24">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-100 px-3 py-1 text-xs font-semibold text-brand-700">
                <flux:icon.sparkles variant="micro" />
                Exclusiva para integrantes
            </span>

            <h1 class="mt-5 text-4xl font-bold tracking-tight text-brand-900 sm:text-6xl">
                Tu tienda interna de ValoraBrands
            </h1>

            <p class="mx-auto mt-5 max-w-xl text-base leading-relaxed text-zinc-600 sm:text-lg">
                Compra productos de la empresa a precio de integrante desde tu celular, en pocos pasos y sin filas.
            </p>

            <div class="mt-8 flex flex-col items-stretch gap-3 sm:flex-row sm:justify-center">
                <flux:button href="{{ $storeUrl }}" variant="primary" icon="shopping-bag" class="h-12 px-6 text-base">
                    @auth Ir a la tienda @else Iniciar sesión @endauth
                </flux:button>
                <flux:button href="{{ $whatsappUrl }}" target="_blank" icon="chat-bubble-left-right" class="h-12 px-6 text-base">
                    Necesito ayuda
                </flux:button>
            </div>
        </div>
    </section>

    {{-- Cómo funciona --}}
    <section class="mx-auto w-full max-w-5xl px-4 pb-16 sm:px-6 lg:px-8">
        <h2 class="text-center text-sm font-semibold uppercase tracking-wider text-brand-700">Cómo funciona</h2>

        <ol class="mt-6 grid gap-4 sm:grid-cols-3">
            @foreach ([
                ['icon' => 'identification', 'title' => 'Inicia sesión', 'text' => 'Entra con tu cédula o tu correo y tu contraseña.'],
                ['icon' => 'shopping-cart', 'title' => 'Arma tu pedido', 'text' => 'Elige tus productos y revisa cuánto te queda de tu límite de compra.'],
                ['icon' => 'truck', 'title' => 'Recíbelo', 'text' => 'Sigue el estado de tu pedido hasta que te lo entreguen.'],
            ] as $step)
                <li class="flex items-start gap-4 rounded-2xl border border-zinc-200 bg-white p-5 sm:flex-col">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-700 text-white">
                        <flux:icon :icon="$step['icon']" class="size-6" />
                    </span>
                    <div>
                        <p class="text-xs font-semibold text-brand-600">Paso {{ $loop->iteration }}</p>
                        <h3 class="mt-0.5 font-semibold text-zinc-900">{{ $step['title'] }}</h3>
                        <p class="mt-1 text-sm text-zinc-600">{{ $step['text'] }}</p>
                    </div>
                </li>
            @endforeach
        </ol>

        <div class="mt-8 flex flex-col items-center gap-3 rounded-2xl bg-zinc-50 p-6 text-center sm:flex-row sm:text-start">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-green-100 text-green-600">
                <flux:icon.chat-bubble-left-right class="size-6" />
            </span>
            <div class="flex-1">
                <p class="font-semibold text-zinc-900">¿No tienes acceso o olvidaste tu contraseña?</p>
                <p class="text-sm text-zinc-600">Escríbenos por WhatsApp y te ayudamos.</p>
            </div>
            <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="text-sm font-semibold text-green-700 hover:text-green-800">
                Abrir WhatsApp &rarr;
            </a>
        </div>
    </section>

    <footer class="mt-auto border-t border-zinc-100 py-6 text-center text-xs text-zinc-400">
        &copy; {{ now()->year }} ValoraBrands · Tiendita
    </footer>
</div>
