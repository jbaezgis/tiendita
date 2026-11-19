<?php

use App\Exceptions\OrderRuleViolation;
use App\Models\Brand;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StoreConfig;
use App\Services\Orders\OrderPlacement;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/**
 * Catálogo y carrito del integrante.
 *
 * El carrito guarda solo datos simples por producto (cantidad, precio final y subtotal); los
 * modelos se cargan aparte en cartProducts. Las reglas de la tienda (límite, existencia, topes,
 * pedido pendiente) se validan aquí para avisar a tiempo y otra vez en OrderPlacement al enviar.
 */
new #[Layout('components.layouts.public')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $categoryFilter = '';

    #[Url(except: '')]
    public string $brandFilter = '';

    public int $perPage = 24;

    /** @var array<int, array{quantity: int, price: float, subtotal: float}> */
    public array $cart = [];

    public bool $showClearCartModal = false;

    public bool $showRemoveItemModal = false;

    public ?int $itemToRemove = null;

    public ?int $detailProductId = null;

    public int $pendingOrders = 0;

    public string $notes = '';

    public int $installments = 1;

    public bool $payrollAuthorized = false;

    public $employee = null;

    public function mount()
    {
        $this->employee = auth()->user()->employee;

        if (! $this->employee) {
            return redirect()->route('login')->with('error', 'No tienes permisos para acceder a esta página');
        }

        $this->pendingOrders = Order::where('employee_id', $this->employee->id)->whereIn('status', Order::OPEN_STATUSES)->count();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function updatedBrandFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'categoryFilter', 'brandFilter']);
        $this->resetPage();
    }

    public function addToCart(Product $product, int $quantity = 1): void
    {
        $currentQuantity = $this->cart[$product->id]['quantity'] ?? 0;

        if (! $this->canSetQuantity($product, $currentQuantity + $quantity)) {
            return;
        }

        $this->cart[$product->id] = [
            'quantity' => $currentQuantity + $quantity,
            'price' => $product->finalPrice(),
            'subtotal' => 0,
        ];

        $this->recalculateCart();

        Flux::toast(
            heading: $currentQuantity > 0 ? 'Producto actualizado' : 'Producto agregado',
            text: $currentQuantity > 0
                ? "{$product->name}: {$this->cart[$product->id]['quantity']} unidades"
                : "Se agregó {$product->name} al carrito",
            variant: 'success',
            position: 'top-right'
        );
    }

    public function addToCartWithQuantity(int $productId): void
    {
        $product = Product::find($productId);

        if ($product) {
            $this->addToCart($product);
        }
    }

    public function updateCartQuantity(int $productId, int $quantity): void
    {
        if (! isset($this->cart[$productId])) {
            return;
        }

        if ($quantity <= 0) {
            unset($this->cart[$productId]);
            $this->recalculateCart();

            return;
        }

        $product = Product::find($productId);

        if (! $product || ! $this->canSetQuantity($product, $quantity)) {
            return;
        }

        $this->cart[$productId]['quantity'] = $quantity;
        $this->recalculateCart();
    }

    public function removeFromCart(int $productId): void
    {
        unset($this->cart[$productId]);
        $this->recalculateCart();

        Flux::toast(
            heading: 'Producto eliminado',
            text: 'El producto fue eliminado del carrito',
            variant: 'success',
            position: 'top-right'
        );
    }

    public function clearCart(): void
    {
        $this->cart = [];
        $this->recalculateCart();
        $this->showClearCartModal = false;
    }

    public function openClearCartModal(): void
    {
        $this->showClearCartModal = true;
    }

    public function closeClearCartModal(): void
    {
        $this->showClearCartModal = false;
    }

    public function openRemoveItemModal(int $productId): void
    {
        $this->itemToRemove = $productId;
        $this->showRemoveItemModal = true;
    }

    public function closeRemoveItemModal(): void
    {
        $this->showRemoveItemModal = false;
        $this->itemToRemove = null;
    }

    public function confirmRemoveItem(): void
    {
        if ($this->itemToRemove) {
            $this->removeFromCart($this->itemToRemove);
            $this->closeRemoveItemModal();
        }
    }

    public function showProduct(int $productId): void
    {
        $this->detailProductId = $productId;
        unset($this->detailProduct);
        Flux::modal('product-detail')->show();
    }

    public function openCart(): void
    {
        Flux::modal('cart-modal')->show();
    }

    public function closeCart(): void
    {
        Flux::modal('cart-modal')->close();
    }

    public function openOrderModal(): void
    {
        if (empty($this->cart)) {
            Flux::toast(heading: 'Carrito vacío', text: 'Agrega productos al carrito antes de crear un pedido', variant: 'error', position: 'top-right');

            return;
        }

        Flux::modal('cart-modal')->close();
        Flux::modal('order-modal')->show();
    }

    public function closeOrderModal(): void
    {
        Flux::modal('order-modal')->close();
    }

    public function createOrder(OrderPlacement $placement)
    {
        $this->validate([
            'notes' => 'nullable|string|max:1000',
            'installments' => 'required|integer|min:1|max:'.max(1, $this->storeConfig->max_installments),
            'payrollAuthorized' => 'accepted',
        ], [
            'notes.max' => 'Las notas no pueden exceder 1000 caracteres',
            'installments.max' => 'La cantidad de cuotas no está permitida',
            'payrollAuthorized.accepted' => 'Debes autorizar el descuento por nómina para enviar el pedido',
        ]);

        try {
            $order = $placement->place(
                $this->employee,
                collect($this->cart)->map(fn ($item) => $item['quantity'])->all(),
                auth()->user(),
                payrollAuthorized: $this->payrollAuthorized,
                installments: $this->installments,
                notes: $this->notes,
            );
        } catch (OrderRuleViolation $violation) {
            Flux::toast(heading: $violation->heading, text: $violation->getMessage(), variant: 'error', position: 'top-right');

            return null;
        }

        $this->reset(['cart', 'notes', 'installments', 'payrollAuthorized']);
        $this->closeOrderModal();

        Flux::toast(
            heading: 'Pedido enviado',
            text: "Tu pedido #{$order->order_number} fue enviado para aprobación",
            variant: 'success',
            position: 'top-right'
        );

        return redirect()->route('public.orders.history');
    }

    /**
     * Valida si el integrante puede tener `$quantity` unidades del producto en el carrito y avisa si no.
     */
    private function canSetQuantity(Product $product, int $quantity): bool
    {
        if (! StoreConfig::isStoreOpen()) {
            Flux::toast(heading: 'Tienda cerrada', text: $this->storeConfig->closureMessageForEmployees(), variant: 'error', position: 'top-right');

            return false;
        }

        if (! $product->is_active) {
            Flux::toast(heading: 'No disponible', text: "{$product->name} ya no está disponible", variant: 'error', position: 'top-right');

            return false;
        }

        $maxQuantity = $product->maxOrderableQuantity();

        if ($maxQuantity !== null && $quantity > $maxQuantity) {
            Flux::toast(
                heading: $maxQuantity === 0 ? 'Agotado' : 'Cantidad máxima',
                text: $maxQuantity === 0 ? "{$product->name} está agotado" : "Puedes pedir hasta {$maxQuantity} unidades de {$product->name}",
                variant: 'warning',
                position: 'top-right'
            );

            return false;
        }

        $purchaseLimit = $this->purchaseLimit;

        if ($purchaseLimit !== null) {
            $currentSubtotal = $this->cart[$product->id]['subtotal'] ?? 0;
            $newTotal = $this->calculateCartTotal() - $currentSubtotal + $product->finalPrice() * $quantity;

            if ($newTotal > $purchaseLimit + 0.001) {
                Flux::toast(
                    heading: 'Límite excedido',
                    text: 'No puedes agregar este producto. El total excedería tu límite de RD$ '.number_format($purchaseLimit, 2),
                    variant: 'error',
                    position: 'top-right'
                );

                return false;
            }
        }

        return true;
    }

    /**
     * Recalcula los subtotales y descarta el caché de las propiedades computadas.
     *
     * Livewire memoiza las propiedades computadas durante todo el request: si una se lee ANTES de
     * mutar el carrito (p. ej. al validar el límite de compra), la vista recibiría ese valor viejo y
     * el total quedaría un paso atrás. Hay que llamar a este método después de cualquier cambio.
     */
    private function recalculateCart(): void
    {
        foreach ($this->cart as &$item) {
            $item['subtotal'] = round($item['price'] * $item['quantity'], 2);
        }
        unset($item);

        unset($this->cartTotal, $this->cartCount, $this->remainingAmount, $this->isNearLimit, $this->cartProducts);
    }

    private function calculateCartTotal(): float
    {
        return (float) collect($this->cart)->sum('subtotal');
    }

    #[Computed]
    public function storeConfig(): StoreConfig
    {
        return StoreConfig::getCurrentConfig();
    }

    /**
     * Lo que el integrante puede gastar en este pedido (límite de su categoría menos lo ya
     * consumido en el mes si el límite es mensual); null si no tiene límite.
     */
    #[Computed]
    public function purchaseLimit(): ?float
    {
        return app(OrderPlacement::class)->remainingLimit($this->employee);
    }

    #[Computed]
    public function cartTotal(): float
    {
        return $this->calculateCartTotal();
    }

    #[Computed]
    public function cartCount(): int
    {
        return (int) collect($this->cart)->sum('quantity');
    }

    #[Computed]
    public function remainingAmount(): ?float
    {
        return $this->purchaseLimit === null ? null : $this->purchaseLimit - $this->cartTotal;
    }

    #[Computed]
    public function isNearLimit(): bool
    {
        if (! $this->purchaseLimit) {
            return false;
        }

        return $this->remainingAmount > 0 && $this->remainingAmount <= $this->purchaseLimit * 0.1;
    }

    /**
     * @return \Illuminate\Support\Collection<int, Product>
     */
    #[Computed]
    public function cartProducts()
    {
        return Product::with('media')->whereIn('id', array_keys($this->cart))->get()->keyBy('id');
    }

    #[Computed]
    public function detailProduct(): ?Product
    {
        return $this->detailProductId
            ? Product::with(['media', 'brand', 'category'])->find($this->detailProductId)
            : null;
    }

    #[Computed]
    public function products()
    {
        return Product::query()
            ->available()
            ->with(['media', 'brand'])
            ->when($this->search, function ($query) {
                $query->where(function ($query) {
                    $query->where('name', 'like', "%{$this->search}%")
                        ->orWhere('code', 'like', "%{$this->search}%")
                        ->orWhere('barcode', $this->search);
                });
            })
            ->when($this->categoryFilter, fn ($query) => $query->where('product_category_id', $this->categoryFilter))
            ->when($this->brandFilter, fn ($query) => $query->where('brand_id', $this->brandFilter))
            ->orderByDesc('is_featured')
            ->orderBy('name')
            ->paginate($this->perPage);
    }

    public function with(): array
    {
        return [
            'productCategories' => ProductCategory::where('is_active', true)->whereHas('products', fn ($query) => $query->available())->orderBy('name')->get(),
            'brands' => Brand::where('is_active', true)->whereHas('products', fn ($query) => $query->available())->orderBy('name')->get(),
        ];
    }
}; ?>

@php
    $storeIsOpen = \App\Models\StoreConfig::isStoreOpen();
    $purchaseLimit = $this->purchaseLimit;
    $cartTotal = $this->cartTotal;
    $limitState = match (true) {
        $purchaseLimit && $cartTotal > $purchaseLimit => 'exceeded',
        $this->isNearLimit => 'near',
        default => 'ok',
    };
@endphp

<div class="{{ empty($cart) ? 'pb-16 md:pb-0' : 'pb-40 md:pb-28' }}">
    <x-public-header active="store">
        <flux:button
            variant="primary"
            wire:click="openCart"
            icon="shopping-cart"
            class="relative"
            aria-label="Abrir carrito"
        >
            <span class="hidden sm:inline">Carrito</span>
            @if($this->cartCount > 0)
                <span class="absolute -top-1.5 -right-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1 text-xs font-semibold text-white ring-2 ring-white">
                    {{ $this->cartCount }}
                </span>
            @endif
        </flux:button>
    </x-public-header>

    <main class="mx-auto max-w-7xl px-4 py-5 sm:px-6 sm:py-8 lg:px-8">
        @if(! $storeIsOpen)
            <flux:callout variant="danger" icon="lock-closed" class="mb-5">
                <flux:callout.heading>Tienda cerrada temporalmente</flux:callout.heading>
                <flux:callout.text>
                    {{ $this->storeConfig->closureMessageForEmployees() }} Tus pedidos anteriores siguen disponibles en Mis Pedidos.
                </flux:callout.text>
            </flux:callout>
        @endif

        @if($pendingOrders > 0)
            <flux:callout variant="warning" icon="clock" class="mb-5">
                <flux:callout.heading>Tienes un pedido pendiente</flux:callout.heading>
                <flux:callout.text>Podrás crear otro cuando el actual sea aprobado o entregado.</flux:callout.text>
                <x-slot name="actions">
                    <flux:button size="sm" href="{{ route('public.orders.history') }}" wire:navigate>Ver mis pedidos</flux:button>
                </x-slot>
            </flux:callout>
        @endif

        {{-- Búsqueda y categorías --}}
        <div class="space-y-3">
            <div class="flex gap-2">
                <flux:input
                    wire:model.live.debounce.300ms="search"
                    type="search"
                    icon="magnifying-glass"
                    placeholder="Buscar por nombre o código..."
                    aria-label="Buscar productos"
                    class="flex-1"
                    clearable
                />
                @if($brands->count() > 1)
                    <flux:select wire:model.live="brandFilter" aria-label="Filtrar por marca" class="max-w-36 sm:max-w-48">
                        <flux:select.option value="">Todas las marcas</flux:select.option>
                        @foreach($brands as $brand)
                            <flux:select.option value="{{ $brand->id }}">{{ $brand->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
            </div>

            <div class="scrollbar-none -mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" role="group" aria-label="Filtrar por categoría">
                @foreach($productCategories->map(fn ($category) => ['id' => (string) $category->id, 'name' => $category->name])->prepend(['id' => '', 'name' => 'Todo']) as $chip)
                    @php($isSelected = (string) $categoryFilter === $chip['id'])
                    <button
                        type="button"
                        wire:click="$set('categoryFilter', '{{ $chip['id'] }}')"
                        aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                        @class([
                            'min-h-10 shrink-0 rounded-full border px-4 text-sm font-medium whitespace-nowrap transition-colors',
                            'border-brand-700 bg-brand-700 text-white' => $isSelected,
                            'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300' => ! $isSelected,
                        ])
                    >
                        {{ $chip['name'] }}
                    </button>
                @endforeach
            </div>
        </div>

        <div class="mt-4 mb-3 flex min-h-8 items-center justify-between gap-3">
            <flux:text size="sm" class="text-zinc-500">
                {{ $this->products->total() }} producto{{ $this->products->total() === 1 ? '' : 's' }}
            </flux:text>

            @if($search !== '' || $categoryFilter !== '' || $brandFilter !== '')
                <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="clearFilters">
                    Limpiar filtros
                </flux:button>
            @endif
        </div>

        {{-- Productos --}}
        @if($this->products->isEmpty())
            <div class="rounded-2xl border border-dashed border-zinc-300 bg-white px-6 py-14 text-center">
                <flux:icon.magnifying-glass class="mx-auto size-10 text-zinc-300" />
                <p class="mt-3 font-semibold text-zinc-900">No encontramos productos</p>
                <p class="mt-1 text-sm text-zinc-500">Prueba con otra palabra o elige otra categoría.</p>
            </div>
        @else
            <div class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
                @foreach ($this->products as $product)
                    @php($inCart = $cart[$product->id] ?? null)
                    @php($imageUrl = $product->mainImageUrl('thumb'))
                    @php($isOutOfStock = $product->isOutOfStock())
                    <article
                        wire:key="product-{{ $product->id }}"
                        @class([
                            'flex flex-col overflow-hidden rounded-2xl border bg-white transition-shadow',
                            'border-brand-600 shadow-md shadow-brand-700/10 ring-1 ring-brand-600' => $inCart,
                            'border-zinc-200 hover:shadow-sm' => ! $inCart,
                        ])
                    >
                        {{--
                            El icono queda de fondo como respaldo: getFirstMediaUrl() devuelve una URL mientras
                            exista el registro en `media`, aunque el archivo ya no esté en disco. Si la imagen
                            falla, se elimina y queda el icono en lugar del recuadro roto del navegador.
                        --}}
                        <button
                            type="button"
                            wire:click="showProduct({{ $product->id }})"
                            class="relative grid aspect-square place-items-center bg-white"
                            aria-label="Ver detalles de {{ $product->name }}"
                        >
                            <flux:icon.photo class="size-10 text-zinc-300" />

                            @if($imageUrl)
                                <img
                                    src="{{ $imageUrl }}"
                                    alt=""
                                    loading="lazy"
                                    decoding="async"
                                    onerror="this.remove()"
                                    @class(['absolute inset-0 aspect-square size-full object-contain p-2', 'opacity-50 grayscale' => $isOutOfStock])
                                >
                            @endif

                            @if($inCart)
                                <span class="absolute top-2 left-2 inline-flex items-center gap-1 rounded-full bg-brand-700 px-2 py-0.5 text-[11px] font-semibold text-white">
                                    <flux:icon.check variant="micro" />
                                    En carrito
                                </span>
                            @elseif($isOutOfStock)
                                <span class="absolute top-2 left-2 rounded-full bg-zinc-800 px-2 py-0.5 text-[11px] font-semibold text-white">Agotado</span>
                            @elseif($product->isLowStock())
                                <span class="absolute top-2 left-2 rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-800">Quedan {{ $product->stock }}</span>
                            @elseif($product->is_featured)
                                <span class="absolute top-2 left-2 inline-flex items-center gap-1 rounded-full bg-brand-100 px-2 py-0.5 text-[11px] font-semibold text-brand-700">
                                    <flux:icon.star variant="micro" />
                                    Destacado
                                </span>
                            @endif
                        </button>

                        <div class="px-3 pt-3">
                            @if($product->brand)
                                <p class="text-[11px] font-semibold tracking-wide text-zinc-400 uppercase">{{ $product->brand->name }}</p>
                            @endif
                            <h3 class="line-clamp-2 min-h-10 text-sm leading-5 font-medium text-zinc-900">
                                {{ $product->name }}
                            </h3>
                            @if($product->presentation)
                                <p class="truncate text-xs text-zinc-500">{{ $product->presentation }}</p>
                            @endif
                        </div>

                        <p class="px-3 pt-1 text-base font-bold text-brand-700">
                            RD$ {{ number_format($product->finalPrice(), 2) }}
                        </p>

                        <footer class="mt-auto p-3">
                            @if($inCart)
                                <div class="flex items-center justify-between rounded-xl bg-brand-50">
                                    <flux:button
                                        variant="subtle"
                                        icon="minus"
                                        class="size-11!"
                                        wire:click.stop="updateCartQuantity({{ $product->id }}, {{ $inCart['quantity'] - 1 }})"
                                        aria-label="Quitar una unidad de {{ $product->name }}"
                                    />
                                    <span class="min-w-8 text-center font-semibold text-brand-800" aria-live="polite">
                                        {{ $inCart['quantity'] }}
                                    </span>
                                    <flux:button
                                        variant="subtle"
                                        icon="plus"
                                        class="size-11!"
                                        wire:click.stop="updateCartQuantity({{ $product->id }}, {{ $inCart['quantity'] + 1 }})"
                                        aria-label="Agregar una unidad de {{ $product->name }}"
                                    />
                                </div>
                            @else
                                <flux:button
                                    variant="primary"
                                    icon="plus"
                                    class="h-11 w-full"
                                    wire:click.stop="addToCartWithQuantity({{ $product->id }})"
                                    :disabled="! $storeIsOpen || $isOutOfStock"
                                >
                                    {{ $isOutOfStock ? 'Agotado' : 'Agregar' }}
                                </flux:button>
                            @endif
                        </footer>
                    </article>
                @endforeach
            </div>
        @endif

        <div class="mt-6">
            {{ $this->products->links() }}
        </div>
    </main>

    {{-- Barra del carrito: queda encima de la navegación inferior en móvil --}}
    @if(! empty($cart))
        <div class="fixed inset-x-0 bottom-[calc(3.5rem+env(safe-area-inset-bottom,0px))] z-30 border-t border-zinc-200 bg-white/95 shadow-[0_-4px_16px_rgb(0_0_0/0.06)] backdrop-blur md:bottom-0 md:pb-[env(safe-area-inset-bottom,0px)]">
            <div class="mx-auto max-w-7xl px-4 py-3 sm:px-6 lg:px-8">
                <div class="flex items-center gap-3">
                    <button type="button" wire:click="openCart" class="min-w-0 flex-1 text-start">
                        <span class="block text-lg leading-tight font-bold text-zinc-900">Total: RD$ {{ number_format($cartTotal, 2) }}</span>
                        <span class="block text-xs text-zinc-500">
                            {{ $this->cartCount }} {{ $this->cartCount === 1 ? 'unidad' : 'unidades' }} · Ver carrito
                        </span>
                    </button>

                    <flux:button
                        variant="primary"
                        icon-trailing="arrow-right"
                        class="h-11 shrink-0"
                        wire:click="openOrderModal"
                        :disabled="$pendingOrders > 0 || $limitState === 'exceeded'"
                    >
                        Crear Pedido
                    </flux:button>
                </div>

                <div class="mt-2">
                    @if($purchaseLimit)
                        <progress
                            class="limit-progress"
                            data-state="{{ $limitState }}"
                            max="{{ $purchaseLimit }}"
                            value="{{ min($cartTotal, $purchaseLimit) }}"
                            aria-label="Uso del límite de compra"
                        ></progress>
                        <p class="mt-1 flex justify-between gap-2 text-xs">
                            <span class="text-zinc-500">Límite: RD$ {{ number_format($purchaseLimit, 2) }}</span>
                            @if($limitState === 'exceeded')
                                <span class="font-medium text-red-600">Límite excedido</span>
                            @else
                                <span @class(['font-medium', 'text-amber-600' => $limitState === 'near', 'text-zinc-600' => $limitState === 'ok'])>
                                    Te quedan RD$ {{ number_format($this->remainingAmount, 2) }}
                                </span>
                            @endif
                        </p>
                    @else
                        <p class="text-xs text-zinc-500">Sin límite de compra</p>
                    @endif

                    @if($pendingOrders > 0)
                        <p class="mt-1 text-xs font-medium text-red-600">Ya tienes un pedido en proceso</p>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Carrito --}}
    <flux:modal name="cart-modal" variant="flyout" class="w-full max-w-md">
        <div class="flex min-h-full flex-col gap-5">
            <div>
                <flux:heading size="lg">Tu carrito</flux:heading>
                <flux:text size="sm">{{ $this->cartCount }} {{ $this->cartCount === 1 ? 'unidad' : 'unidades' }}</flux:text>
            </div>

            @if(empty($cart))
                <div class="py-12 text-center">
                    <flux:icon.shopping-cart class="mx-auto size-12 text-zinc-300" />
                    <p class="mt-3 font-medium text-zinc-700">Tu carrito está vacío</p>
                    <p class="text-sm text-zinc-500">Agrega productos para comenzar</p>
                </div>
            @else
                <ul class="divide-y divide-zinc-100">
                    @foreach($cart as $productId => $item)
                        <li wire:key="cart-item-{{ $productId }}" class="flex gap-3 py-3">
                            <div class="relative grid size-16 shrink-0 place-items-center overflow-hidden rounded-xl bg-zinc-100">
                                <flux:icon.photo class="size-6 text-zinc-300" />
                                @php($cartProduct = $this->cartProducts->get($productId))
                                @if($cartProduct?->mainImageUrl('thumb'))
                                    <img
                                        src="{{ $cartProduct->mainImageUrl('thumb') }}"
                                        alt=""
                                        loading="lazy"
                                        onerror="this.remove()"
                                        class="absolute inset-0 size-full object-cover"
                                    >
                                @endif
                            </div>

                            <div class="min-w-0 flex-1">
                                <p class="line-clamp-2 text-sm font-medium text-zinc-900">{{ $cartProduct?->name }}</p>
                                <p class="text-xs text-zinc-500">RD$ {{ number_format($item['price'], 2) }} c/u</p>

                                <div class="mt-2 flex items-center justify-between gap-2">
                                    <div class="flex items-center rounded-lg border border-zinc-200">
                                        <flux:button
                                            size="sm"
                                            variant="ghost"
                                            icon="minus"
                                            class="size-10!"
                                            wire:click="updateCartQuantity({{ $productId }}, {{ $item['quantity'] - 1 }})"
                                            aria-label="Quitar una unidad"
                                        />
                                        <span class="min-w-7 text-center text-sm font-semibold">{{ $item['quantity'] }}</span>
                                        <flux:button
                                            size="sm"
                                            variant="ghost"
                                            icon="plus"
                                            class="size-10!"
                                            wire:click="updateCartQuantity({{ $productId }}, {{ $item['quantity'] + 1 }})"
                                            aria-label="Agregar una unidad"
                                        />
                                    </div>
                                    <span class="text-sm font-semibold text-zinc-900">RD$ {{ number_format($item['subtotal'], 2) }}</span>
                                </div>
                            </div>

                            <flux:button
                                size="sm"
                                variant="ghost"
                                icon="trash"
                                class="size-10! text-zinc-400 hover:text-red-600"
                                wire:click="openRemoveItemModal({{ $productId }})"
                                aria-label="Eliminar {{ $cartProduct?->name }}"
                            />
                        </li>
                    @endforeach
                </ul>

                <div class="mt-auto space-y-3 border-t border-zinc-200 pt-4">
                    <div class="flex items-baseline justify-between">
                        <span class="text-zinc-600">Total</span>
                        <span class="text-xl font-bold text-zinc-900">RD$ {{ number_format($cartTotal, 2) }}</span>
                    </div>

                    <flux:button variant="primary" class="h-11 w-full" wire:click="openOrderModal" :disabled="$pendingOrders > 0">
                        Crear Pedido
                    </flux:button>
                    <flux:button variant="ghost" class="w-full" icon="trash" wire:click="openClearCartModal">
                        Vaciar carrito
                    </flux:button>
                </div>
            @endif
        </div>
    </flux:modal>

    {{-- Confirmar pedido --}}
    <flux:modal name="order-modal" class="w-full max-w-lg">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Confirmar pedido</flux:heading>
                <flux:text>Revisa tu pedido antes de enviarlo a aprobación.</flux:text>
            </div>

            <ul class="max-h-60 divide-y divide-zinc-100 overflow-y-auto rounded-xl border border-zinc-200 px-3">
                @foreach($cart as $productId => $item)
                    <li class="flex items-start justify-between gap-3 py-2.5">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-zinc-900">{{ $this->cartProducts->get($productId)?->name }}</p>
                            <p class="text-xs text-zinc-500">{{ $item['quantity'] }} × RD$ {{ number_format($item['price'], 2) }}</p>
                        </div>
                        <span class="shrink-0 text-sm font-semibold text-zinc-900">RD$ {{ number_format($item['subtotal'], 2) }}</span>
                    </li>
                @endforeach
            </ul>

            <div class="flex items-baseline justify-between rounded-xl bg-brand-50 px-4 py-3">
                <span class="font-medium text-brand-900">Total a pagar <span class="text-xs font-normal text-brand-700">(ITBIS incluido)</span></span>
                <span class="text-xl font-bold text-brand-700">RD$ {{ number_format($cartTotal, 2) }}</span>
            </div>

            @if($this->storeConfig->max_installments > 1)
                <flux:radio.group wire:model.live="installments" label="Descuento por nómina" variant="segmented" size="sm">
                    @foreach(range(1, $this->storeConfig->max_installments) as $option)
                        <flux:radio value="{{ $option }}" label="{{ $option === 1 ? '1 pago' : $option.' cuotas' }}" />
                    @endforeach
                </flux:radio.group>
                @if($installments > 1)
                    <flux:text size="sm" class="-mt-3">
                        {{ $installments }} cuotas de RD$ {{ number_format($cartTotal / $installments, 2) }}
                    </flux:text>
                @endif
            @endif

            <flux:textarea
                wire:model="notes"
                label="Notas (opcional)"
                placeholder="¿Algo que debamos saber sobre tu pedido?"
                rows="2"
            />

            <flux:field variant="inline">
                <flux:checkbox wire:model="payrollAuthorized" />
                <flux:label class="leading-snug!">
                    Autorizo que el total de RD$ {{ number_format($cartTotal, 2) }} (ITBIS incluido) se descuente de mi nómina{{ $installments > 1 ? " en {$installments} cuotas" : '' }}.
                </flux:label>
                <flux:error name="payrollAuthorized" />
            </flux:field>

            @if($this->storeConfig->store_policies)
                <details class="rounded-xl bg-zinc-50 px-4 py-3 text-sm text-zinc-600">
                    <summary class="cursor-pointer font-medium text-zinc-800">Políticas de la tienda</summary>
                    <div class="mt-2 whitespace-pre-line">{{ $this->storeConfig->store_policies }}</div>
                </details>
            @endif

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:button variant="ghost" wire:click="closeOrderModal">Seguir comprando</flux:button>
                <flux:button variant="primary" icon="paper-airplane" wire:click="createOrder">Enviar pedido</flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Vaciar carrito --}}
    <flux:modal name="clear-cart-modal" wire:model="showClearCartModal" class="w-full max-w-sm">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">¿Vaciar el carrito?</flux:heading>
                <flux:text>Se quitarán todos los productos del carrito.</flux:text>
            </div>
            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:button variant="ghost" wire:click="closeClearCartModal">Cancelar</flux:button>
                <flux:button variant="danger" wire:click="clearCart">Vaciar carrito</flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Eliminar producto --}}
    <flux:modal name="remove-item-modal" wire:model="showRemoveItemModal" class="w-full max-w-sm">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">¿Eliminar producto?</flux:heading>
                @if($itemToRemove && isset($cart[$itemToRemove]))
                    <flux:text>
                        {{ $this->cartProducts->get($itemToRemove)?->name }}
                        ({{ $cart[$itemToRemove]['quantity'] }} × RD$ {{ number_format($cart[$itemToRemove]['price'], 2) }})
                    </flux:text>
                @endif
            </div>
            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:button variant="ghost" wire:click="closeRemoveItemModal">Cancelar</flux:button>
                <flux:button variant="danger" wire:click="confirmRemoveItem">Eliminar</flux:button>
            </div>
        </div>
    </flux:modal>
    {{-- Detalle del producto --}}
    <flux:modal name="product-detail" variant="flyout" position="bottom" class="max-h-[90svh] md:max-w-2xl md:mx-auto">
        @if($product = $this->detailProduct)
            @php($images = collect([$product->getFirstMedia('images')])->merge($product->galleryImages())->filter())
            <div class="space-y-5">
                @if($images->isNotEmpty())
                    <div class="scrollbar-none -mx-6 flex snap-x snap-mandatory gap-3 overflow-x-auto px-6" role="region" aria-label="Imágenes de {{ $product->name }}" tabindex="0">
                        @foreach($images as $image)
                            <img
                                src="{{ $image->getUrl() }}"
                                alt="{{ $loop->first ? $product->name : '' }}"
                                loading="lazy"
                                class="aspect-square w-4/5 shrink-0 snap-center rounded-2xl border border-zinc-100 bg-white object-contain p-3 sm:w-64"
                            >
                        @endforeach
                    </div>
                @endif

                <div>
                    @if($product->brand)
                        <p class="text-xs font-semibold tracking-wide text-zinc-400 uppercase">{{ $product->brand->name }}</p>
                    @endif
                    <flux:heading size="lg" class="text-balance">{{ $product->name }}</flux:heading>
                    <p class="mt-1 text-sm text-zinc-500">
                        {{ collect([$product->presentation, 'Código '.$product->code])->filter()->implode(' · ') }}
                    </p>
                </div>

                <div class="flex items-end justify-between gap-3">
                    <div>
                        <p class="text-2xl font-bold text-brand-700">RD$ {{ number_format($product->finalPrice(), 2) }}</p>
                        <p class="text-xs text-zinc-500">
                            {{ $product->tax_type === \App\Enums\TaxType::Exempt ? 'Exento de ITBIS' : 'ITBIS incluido' }}
                        </p>
                    </div>
                    @if($product->isOutOfStock())
                        <flux:badge color="zinc">Agotado</flux:badge>
                    @elseif($product->max_per_order)
                        <flux:text size="sm">Máximo {{ $product->max_per_order }} por pedido</flux:text>
                    @endif
                </div>

                @if($product->description)
                    <div class="rich-text text-sm text-zinc-700">{!! $product->description !!}</div>
                @endif

                @if(filled($product->specifications))
                    <dl class="divide-y divide-zinc-100 rounded-xl border border-zinc-200 text-sm">
                        @foreach($product->specifications as $label => $value)
                            @if(filled($value))
                                <div class="flex justify-between gap-4 px-4 py-2.5">
                                    <dt class="text-zinc-500">{{ $label }}</dt>
                                    <dd class="text-end font-medium text-zinc-900">{{ $value }}</dd>
                                </div>
                            @endif
                        @endforeach
                    </dl>
                @endif

                @if(isset($cart[$product->id]))
                    <flux:button variant="primary" class="h-11 w-full" icon="shopping-cart" wire:click="openCart">
                        En tu carrito ({{ $cart[$product->id]['quantity'] }}) · Ver carrito
                    </flux:button>
                @else
                    <flux:button
                        variant="primary"
                        class="h-11 w-full"
                        icon="plus"
                        wire:click="addToCartWithQuantity({{ $product->id }})"
                        :disabled="! $storeIsOpen || $product->isOutOfStock()"
                    >
                        Agregar al carrito
                    </flux:button>
                @endif
            </div>
        @endif
    </flux:modal>
</div>
