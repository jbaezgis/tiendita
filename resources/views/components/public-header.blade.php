{{--
    Navegación de la tienda pública.
      - Header fijo arriba: logo, enlaces (solo escritorio), acciones del slot (p. ej. el carrito) y menú del integrante.
      - Barra inferior (solo móvil): Tienda, Mis pedidos y Perfil, al alcance del pulgar.
    `active` indica la sección actual; se pasa desde cada página porque el header se vuelve a
    renderizar en las peticiones de Livewire, donde request()->routeIs() ya no apunta a la página.
--}}
@props(['user' => null, 'active' => null])

@php
    $user = $user ?? auth()->user();

    $sections = [
        'store' => ['label' => 'Tienda', 'icon' => 'shopping-bag', 'route' => 'public.orders'],
        'orders' => ['label' => 'Mis Pedidos', 'icon' => 'clipboard-document-list', 'route' => 'public.orders.history'],
        'profile' => ['label' => 'Mi Perfil', 'icon' => 'user-circle', 'route' => 'public.profile'],
    ];
@endphp

<header class="sticky top-0 z-40 border-b border-zinc-200/80 bg-white/90 backdrop-blur supports-[backdrop-filter]:bg-white/75">
    <div class="mx-auto flex h-14 max-w-7xl items-center gap-3 px-4 sm:h-16 sm:px-6 lg:px-8">
        <a href="{{ route('public.orders') }}" wire:navigate class="flex shrink-0 items-center gap-3">
            <img
                src="{{ asset('images/logo-tiendita.png') }}"
                alt="Tiendita ValoraBrands"
                class="h-7 w-auto sm:h-9"
            />
        </a>

        <nav class="ms-4 hidden items-center gap-1 md:flex">
            @foreach (['store', 'orders'] as $key)
                <a
                    href="{{ route($sections[$key]['route']) }}"
                    wire:navigate
                    @class([
                        'rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                        'bg-brand-50 text-brand-700' => $active === $key,
                        'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900' => $active !== $key,
                    ])
                    @if ($active === $key) aria-current="page" @endif
                >
                    {{ $sections[$key]['label'] }}
                </a>
            @endforeach
        </nav>

        <div class="ms-auto flex items-center gap-2">
            {{ $slot }}

            <flux:dropdown position="bottom" align="end">
                <flux:profile :initials="$user->initials()" icon-trailing="chevron-down" />

                <flux:menu>
                    <div class="flex items-center gap-2 px-2 py-1.5 text-start text-sm">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand-100 font-semibold text-brand-700">
                            {{ $user->initials() }}
                        </span>
                        <div class="grid flex-1 leading-tight">
                            <span class="truncate font-semibold">{{ $user->name }}</span>
                            <span class="truncate text-xs text-zinc-500">{{ $user->email }}</span>
                        </div>
                    </div>

                    <flux:menu.separator />

                    <flux:menu.item :href="route('public.orders.history')" icon="clipboard-document-list" wire:navigate>
                        Mis Pedidos
                    </flux:menu.item>
                    <flux:menu.item :href="route('public.profile')" icon="cog" wire:navigate>
                        Mi Perfil
                    </flux:menu.item>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                            Cerrar sesión
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </div>
    </div>
</header>

<nav class="fixed inset-x-0 bottom-0 z-40 border-t border-zinc-200 bg-white pb-[env(safe-area-inset-bottom)] md:hidden" aria-label="Navegación principal">
    <div class="grid grid-cols-3">
        @foreach ($sections as $key => $section)
            <a
                href="{{ route($section['route']) }}"
                wire:navigate
                @class([
                    'flex min-h-14 flex-col items-center justify-center gap-0.5 text-[11px] font-medium',
                    'text-brand-700' => $active === $key,
                    'text-zinc-500' => $active !== $key,
                ])
                @if ($active === $key) aria-current="page" @endif
            >
                <flux:icon :icon="$section['icon']" :variant="$active === $key ? 'solid' : 'outline'" class="size-6" />
                {{ $section['label'] }}
            </a>
        @endforeach
    </div>
</nav>
