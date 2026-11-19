<x-layouts.public :title="config('app.name').' - Tienda cerrada'">
    <div class="pb-20 md:pb-0">
        <x-public-header active="store" />

        <main class="mx-auto flex max-w-md flex-col items-center px-4 py-12 text-center sm:py-20">
            <span class="flex size-16 items-center justify-center rounded-full bg-brand-100 text-brand-700">
                <flux:icon.lock-closed class="size-8" />
            </span>

            <h1 class="mt-5 text-2xl font-bold text-balance text-zinc-900">La tienda está cerrada temporalmente</h1>
            <p class="mt-2 text-zinc-600">{{ $message ?? 'La tienda está cerrada temporalmente.' }}</p>

            <ul class="mt-6 w-full space-y-2 rounded-2xl border border-zinc-200 bg-white p-4 text-start text-sm text-zinc-600">
                <li class="flex gap-2">
                    <flux:icon.check-circle variant="mini" class="shrink-0 text-brand-600" />
                    Tus pedidos anteriores siguen visibles en Mis Pedidos.
                </li>
                <li class="flex gap-2">
                    <flux:icon.check-circle variant="mini" class="shrink-0 text-brand-600" />
                    Los pedidos ya aprobados se entregan con normalidad.
                </li>
            </ul>

            <div class="mt-6 flex w-full flex-col gap-2">
                <flux:button href="{{ route('public.orders.history') }}" variant="primary" icon="clipboard-document-list" class="h-11 w-full">
                    Ver mis pedidos
                </flux:button>
                @role('Super Admin|admin')
                    <flux:button href="{{ route('dashboard') }}" variant="ghost" icon="home" class="w-full">
                        Ir al Dashboard
                    </flux:button>
                @endrole
            </div>
        </main>
    </div>
</x-layouts.public>
