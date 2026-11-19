<?php

use App\Models\Order;
use App\Models\Employee;
use Livewire\WithPagination;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Flux\Flux;

new #[Layout('components.layouts.public')] class extends Component {
    use WithPagination;

    protected $queryString = [
        'search' => ['except' => ''],
        'statusFilter' => ['except' => ''],
    ];

    public $search = '';
    public $statusFilter = '';
    public $perPage = 10;
    public $sortBy = 'created_at';
    public $sortDirection = 'desc';
    
    // Modal states
    public $showOrderModal = false;
    public $selectedOrder = null;
    
    // Employee data
    public $employee = null;

    public function mount()
    {
        // Get current authenticated user's employee record
        $this->employee = auth()->user()->employee;
        
        if (!$this->employee) {
            return redirect()->route('login')->with('error', 'No tienes permisos para acceder a esta página');
        }
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updatedStatusFilter()
    {
        $this->resetPage();
    }

    public function sort($column) 
    {
        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'asc';
        }
    }

    public function viewOrder(Order $order)
    {
        // Ensure the order belongs to the current employee
        if ($order->employee_id !== $this->employee->id) {
            Flux::toast(
                heading: 'Error',
                text: 'No tienes permisos para ver este pedido',
                variant: 'error',
                position: 'top-right'
            );
            return;
        }

        $this->selectedOrder = $order->load(['items.product', 'approver', 'rejector']);
        $this->showOrderModal = true;
    }

    public function closeOrderModal()
    {
        $this->showOrderModal = false;
        $this->selectedOrder = null;
    }

    public ?int $orderToCancel = null;

    public function confirmCancelOrder(int $orderId): void
    {
        $this->orderToCancel = $orderId;
        Flux::modal('cancel-order-modal')->show();
    }

    public function cancelOrder(Order $order)
    {
        $this->orderToCancel = null;
        Flux::modal('cancel-order-modal')->close();

        // Ensure the order belongs to the current employee and can be cancelled
        if ($order->employee_id !== $this->employee->id || !in_array($order->status, ['pending'])) {
            Flux::toast(
                heading: 'Error',
                text: 'No se puede cancelar este pedido',
                variant: 'error',
                position: 'top-right'
            );
            return;
        }

        $order->cancel(auth()->user(), 'Cancelado por el integrante');

        Flux::toast(
            heading: 'Pedido cancelado',
            text: "El pedido #{$order->order_number} ha sido cancelado exitosamente",
            variant: 'success',
            position: 'top-right'
        );
    }

    public function getOrdersProperty()
    {
        $query = Order::where('employee_id', $this->employee->id)
            ->with(['items.product', 'approver', 'rejector']);

        if ($this->search) {
            $query->where('order_number', 'like', "%{$this->search}%");
        }

        if ($this->statusFilter) {
            $query->where('status', $this->statusFilter);
        }

        return $query->orderBy($this->sortBy, $this->sortDirection)->paginate($this->perPage);
    }

    /**
     * Cantidad de pedidos del integrante por estado, sobre todos sus pedidos y no solo la página actual.
     *
     * @return array<string, int>
     */
    public function getStatusCountsProperty(): array
    {
        return Order::where('employee_id', $this->employee->id)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    public function with(): array
    {
        return [
            'statusOptions' => Order::getStatusOptions(),
        ];
    }
}; ?>

@php
    $statusCounts = $this->statusCounts;
    $filterChips = collect(['' => 'Todos'] + $statusOptions)
        ->map(fn ($label, $key) => [
            'key' => (string) $key,
            'label' => $label,
            'count' => $key === '' ? array_sum($statusCounts) : ($statusCounts[$key] ?? 0),
        ])
        ->filter(fn ($chip) => $chip['key'] === '' || $chip['count'] > 0 || $statusFilter === $chip['key']);

    $steps = ['pending' => 'Recibido', 'approved' => 'Aprobado', 'ready' => 'Listo', 'delivered' => 'Entregado'];
@endphp

<div class="pb-20 md:pb-0">
    <x-public-header active="orders" />

    <main class="mx-auto max-w-3xl px-4 py-5 sm:px-6 sm:py-8">
        <div class="flex items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-balance text-zinc-900">Mis Pedidos</h1>
                <p class="text-sm text-zinc-500">Sigue el estado de tus pedidos</p>
            </div>
            <flux:button href="{{ route('public.orders') }}" icon="shopping-bag" size="sm" wire:navigate class="hidden sm:inline-flex">
                Seguir comprando
            </flux:button>
        </div>

        {{-- Filtros --}}
        <div class="mt-5 space-y-3">
            <div class="scrollbar-none -mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" role="group" aria-label="Filtrar por estado">
                @foreach($filterChips as $chip)
                    @php($isSelected = (string) $statusFilter === $chip['key'])
                    <button
                        type="button"
                        wire:click="$set('statusFilter', '{{ $chip['key'] }}')"
                        aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                        @class([
                            'inline-flex min-h-10 shrink-0 items-center gap-1.5 rounded-full border px-4 text-sm font-medium whitespace-nowrap transition-colors',
                            'border-brand-700 bg-brand-700 text-white' => $isSelected,
                            'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300' => ! $isSelected,
                        ])
                    >
                        {{ $chip['label'] }}
                        <span @class(['rounded-full px-1.5 text-xs', 'bg-white/20' => $isSelected, 'bg-zinc-100 text-zinc-500' => ! $isSelected])>
                            {{ $chip['count'] }}
                        </span>
                    </button>
                @endforeach
            </div>

            <flux:input
                wire:model.live.debounce.300ms="search"
                type="search"
                icon="magnifying-glass"
                placeholder="Buscar por número de pedido..."
                aria-label="Buscar pedido"
                clearable
            />
        </div>

        {{-- Pedidos --}}
        <div class="mt-5 space-y-4">
            @forelse ($this->orders as $order)
                @php($stepIndex = array_search($order->status, array_keys($steps), true))
                <article wire:key="order-{{ $order->id }}" class="overflow-hidden rounded-2xl border border-zinc-200 bg-white">
                    <header class="flex items-start justify-between gap-3 p-4 pb-3">
                        <div class="min-w-0">
                            <h2 class="font-semibold text-zinc-900">Pedido {{ $order->order_number }}</h2>
                            <p class="text-xs text-zinc-500">
                                {{ $order->order_date->format('d/m/Y') }} · {{ $order->created_at->format('h:i A') }}
                            </p>
                        </div>
                        <flux:badge :color="$order->getStatusColor()" size="sm">
                            {{ $statusOptions[$order->status] ?? $order->status }}
                        </flux:badge>
                    </header>

                    {{-- Progreso: solo aplica al flujo normal (pendiente → aprobado → listo → entregado) --}}
                    @if($stepIndex !== false)
                        <ol class="grid grid-cols-4 gap-2 px-4" aria-label="Progreso del pedido">
                            @foreach($steps as $stepStatus => $stepLabel)
                                @php($isDone = $loop->index <= $stepIndex)
                                <li @if($loop->index === $stepIndex) aria-current="step" @endif>
                                    <span @class(['block h-1.5 rounded-full', 'bg-brand-600' => $isDone, 'bg-zinc-200' => ! $isDone])></span>
                                    <span @class(['mt-1 flex items-center gap-1 text-[11px]', 'font-semibold text-brand-700' => $isDone, 'text-zinc-400' => ! $isDone])>
                                        @if($isDone)
                                            <flux:icon.check-circle variant="micro" />
                                        @endif
                                        {{ $stepLabel }}
                                    </span>
                                </li>
                            @endforeach
                        </ol>
                    @elseif($order->status === 'rejected')
                        <div class="mx-4 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">
                            <span class="font-medium">Rechazado.</span>
                            {{ $order->rejection_reason ?: 'Comunícate con el administrador para más detalles.' }}
                        </div>
                    @elseif($order->status === 'cancelled')
                        <div class="mx-4 rounded-xl bg-zinc-50 px-3 py-2 text-sm text-zinc-600">
                            Cancelaste este pedido.
                        </div>
                    @endif

                    <ul class="mt-3 space-y-1 px-4 text-sm">
                        @foreach($order->items->take(3) as $item)
                            <li class="flex justify-between gap-3">
                                <span @class(['min-w-0 truncate', 'text-zinc-700' => $item->status !== 'cancelled', 'text-zinc-400 line-through' => $item->status === 'cancelled' && ! in_array($order->status, ['rejected', 'cancelled'])])>{{ $item->displayName() }}</span>
                                <span class="shrink-0 text-zinc-500">× {{ $item->effectiveQuantity() }}</span>
                            </li>
                        @endforeach
                        @if($order->items->count() > 3)
                            <li class="text-xs text-zinc-500">y {{ $order->items->count() - 3 }} producto(s) más</li>
                        @endif
                    </ul>

                    <footer class="mt-4 flex items-center justify-between gap-3 border-t border-zinc-100 bg-zinc-50/60 px-4 py-3">
                        <div>
                            <p class="text-xs text-zinc-500">Total</p>
                            <p class="font-bold text-zinc-900">RD$ {{ number_format($order->total, 2) }}</p>
                        </div>
                        <div class="flex items-center gap-1">
                            @if($order->status === 'pending')
                                <flux:button
                                    variant="ghost"
                                    size="sm"
                                    class="text-red-600"
                                    wire:click="confirmCancelOrder({{ $order->id }})"
                                >
                                    Cancelar
                                </flux:button>
                            @endif
                            <flux:button size="sm" icon-trailing="chevron-right" wire:click="viewOrder({{ $order->id }})">
                                Ver detalle
                            </flux:button>
                        </div>
                    </footer>
                </article>
            @empty
                <div class="rounded-2xl border border-dashed border-zinc-300 bg-white px-6 py-14 text-center">
                    <flux:icon.clipboard-document-list class="mx-auto size-10 text-zinc-300" />
                    @if($search !== '' || $statusFilter !== '')
                        <p class="mt-3 font-semibold text-zinc-900">No hay pedidos con ese filtro</p>
                        <p class="mt-1 text-sm text-zinc-500">Prueba con otro estado o número de pedido.</p>
                    @else
                        <p class="mt-3 font-semibold text-zinc-900">Aún no tienes pedidos</p>
                        <p class="mt-1 text-sm text-zinc-500">Cuando hagas tu primer pedido podrás seguirlo aquí.</p>
                        <flux:button href="{{ route('public.orders') }}" variant="primary" icon="shopping-bag" class="mt-5" wire:navigate>
                            Ir a la tienda
                        </flux:button>
                    @endif
                </div>
            @endforelse
        </div>

        @if($this->orders->hasPages())
            <div class="mt-6">
                {{ $this->orders->links() }}
            </div>
        @endif
    </main>

    {{-- Detalle del pedido --}}
    <flux:modal name="order-details-modal" wire:model="showOrderModal" class="w-full max-w-lg">
        @if($selectedOrder)
            <div class="space-y-5">
                <div class="flex items-start justify-between gap-3 pe-8">
                    <div>
                        <flux:heading size="lg">Pedido {{ $selectedOrder->order_number }}</flux:heading>
                        <flux:text size="sm">{{ $selectedOrder->order_date->format('d/m/Y') }} · {{ $selectedOrder->created_at->format('h:i A') }}</flux:text>
                    </div>
                    <flux:badge :color="$selectedOrder->getStatusColor()" size="sm">
                        {{ $statusOptions[$selectedOrder->status] ?? $selectedOrder->status }}
                    </flux:badge>
                </div>

                <ul class="divide-y divide-zinc-100 rounded-xl border border-zinc-200 px-3">
                    @foreach($selectedOrder->items as $item)
                        <li class="flex items-start justify-between gap-3 py-2.5">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-zinc-900">{{ $item->displayName() }}</p>
                                <p class="text-xs text-zinc-500">
                                    {{ $item->effectiveQuantity() }} × RD$ {{ number_format($item->price, 2) }}
                                    @if($item->approved_quantity !== null && $item->approved_quantity !== $item->quantity)
                                        <span class="text-amber-600">(pediste {{ $item->quantity }})</span>
                                    @endif
                                </p>
                            </div>
                            <span class="shrink-0 text-sm font-semibold text-zinc-900">RD$ {{ number_format($item->subtotal, 2) }}</span>
                        </li>
                    @endforeach
                </ul>

                <dl class="space-y-1 rounded-xl bg-brand-50 px-4 py-3 text-sm">
                    <div class="flex justify-between text-brand-900/70"><dt>Subtotal</dt><dd>RD$ {{ number_format($selectedOrder->subtotal, 2) }}</dd></div>
                    <div class="flex justify-between text-brand-900/70"><dt>ITBIS</dt><dd>RD$ {{ number_format($selectedOrder->tax_total, 2) }}</dd></div>
                    <div class="flex items-baseline justify-between pt-1"><dt class="font-medium text-brand-900">Total</dt><dd class="text-xl font-bold text-brand-700">RD$ {{ number_format($selectedOrder->total, 2) }}</dd></div>
                    @if($selectedOrder->installments > 1)
                        <div class="flex justify-between text-brand-900/70"><dt>Descuento por nómina</dt><dd>{{ $selectedOrder->installments }} cuotas de RD$ {{ number_format($selectedOrder->installmentAmount(), 2) }}</dd></div>
                    @endif
                </dl>

                @if($selectedOrder->status === 'rejected' && $selectedOrder->rejection_reason)
                    <flux:callout variant="danger" icon="x-circle">
                        <flux:callout.heading>Motivo del rechazo</flux:callout.heading>
                        <flux:callout.text>{{ $selectedOrder->rejection_reason }}</flux:callout.text>
                    </flux:callout>
                @endif

                @if($selectedOrder->notes)
                    <div>
                        <p class="text-xs font-medium text-zinc-500">Tus notas</p>
                        <p class="mt-1 text-sm text-zinc-700">{{ $selectedOrder->notes }}</p>
                    </div>
                @endif

                <div class="flex justify-end">
                    <flux:button variant="ghost" wire:click="closeOrderModal">Cerrar</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>

    {{-- Confirmar cancelación --}}
    <flux:modal name="cancel-order-modal" class="w-full max-w-sm">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">¿Cancelar este pedido?</flux:heading>
                <flux:text>Esta acción no se puede deshacer. Podrás crear un pedido nuevo después.</flux:text>
            </div>
            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:modal.close>
                    <flux:button variant="ghost" class="w-full">No, mantener</flux:button>
                </flux:modal.close>
                @if($orderToCancel)
                    <flux:button variant="danger" wire:click="cancelOrder({{ $orderToCancel }})">Sí, cancelar pedido</flux:button>
                @endif
            </div>
        </div>
    </flux:modal>
</div>
