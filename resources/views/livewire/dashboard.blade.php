<?php

use App\Models\Order;
use App\Models\Product;
use App\Models\StoreConfig;
use App\Services\Reports\SalesReport;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * Inicio del admin: lo que requiere atención hoy, indicadores del mes y tendencia de ventas.
 */
new #[Layout('components.layouts.app')] class extends Component {
    public function with(): array
    {
        $month = new SalesReport(now()->startOfMonth(), now()->endOfDay());
        $lastMonth = new SalesReport(now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfDay());
        $last30 = new SalesReport(now()->subDays(29)->startOfDay(), now()->endOfDay());

        $openOrders = Order::whereIn('status', ['pending', 'approved', 'ready'])
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'storeIsOpen' => StoreConfig::isStoreOpen(),
            'config' => StoreConfig::getCurrentConfig(),
            'openOrders' => $openOrders,
            'payrollPending' => Order::where('status', 'delivered')->whereNull('payroll_reported_at')->count(),
            'lowStock' => Product::available()->where('track_inventory', true)->whereColumn('stock', '<=', 'min_stock')->orderBy('stock')->limit(6)->get(['id', 'name', 'stock', 'min_stock']),
            'month' => $month->totals(),
            'lastMonth' => $lastMonth->totals(),
            'series' => $last30->series(),
            'topProducts' => $month->byProduct()->take(5),
            'recentOrders' => Order::with('employee:id,name')->latest()->limit(6)->get(),
        ];
    }
}; ?>

@php
    $change = fn (float $current, float $previous) => $previous > 0 ? round(($current - $previous) / $previous * 100) : null;
    $kpis = [
        ['label' => 'Ventas del mes', 'value' => 'RD$ '.number_format($month['total'], 0), 'change' => $change($month['total'], $lastMonth['total'])],
        ['label' => 'Pedidos vendidos', 'value' => number_format($month['orders']), 'change' => $change($month['orders'], $lastMonth['orders'])],
        ['label' => 'Ticket promedio', 'value' => 'RD$ '.number_format($month['average'], 0), 'change' => $change($month['average'], $lastMonth['average'])],
        ['label' => 'Integrantes que compraron', 'value' => number_format($month['buyers']), 'change' => $change($month['buyers'], $lastMonth['buyers'])],
    ];
    $tasks = array_filter([
        ($openOrders['pending'] ?? 0) > 0 ? ['label' => 'pedidos por aprobar', 'count' => $openOrders['pending'], 'icon' => 'clock', 'href' => route('orders.index', ['view' => 'board'])] : null,
        ($openOrders['approved'] ?? 0) > 0 ? ['label' => 'pedidos por preparar', 'count' => $openOrders['approved'], 'icon' => 'archive-box', 'href' => route('orders.index', ['view' => 'board'])] : null,
        ($openOrders['ready'] ?? 0) > 0 ? ['label' => 'pedidos listos para entregar', 'count' => $openOrders['ready'], 'icon' => 'hand-raised', 'href' => route('orders.index', ['view' => 'board'])] : null,
        $payrollPending > 0 ? ['label' => 'pedidos entregados por enviar a nómina', 'count' => $payrollPending, 'icon' => 'banknotes', 'href' => route('reports.payroll')] : null,
        $lowStock->isNotEmpty() ? ['label' => 'productos con existencia baja', 'count' => $lowStock->count(), 'icon' => 'exclamation-triangle', 'href' => route('products.index', ['statusFilter' => 'low_stock'])] : null,
    ]);
@endphp

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Hola, {{ str(auth()->user()->name)->before(' ') }}</flux:heading>
            <flux:text class="mt-1">{{ now()->translatedFormat('l j \d\e F') }}</flux:text>
        </div>
        <a href="{{ route('store-config.index') }}" wire:navigate>
            <flux:badge :color="$storeIsOpen ? 'green' : 'amber'" :icon="$storeIsOpen ? 'building-storefront' : 'lock-closed'" size="lg">
                {{ $storeIsOpen ? 'Tienda abierta' : 'Tienda cerrada temporalmente' }}
            </flux:badge>
        </a>
    </div>

    {{-- Pendientes --}}
    <flux:card>
        <flux:heading>Por atender</flux:heading>
        @if($tasks === [])
            <flux:text class="mt-2 flex items-center gap-2"><flux:icon.check-circle variant="mini" class="text-green-600" /> Todo al día.</flux:text>
        @else
            <ul class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($tasks as $task)
                    <li>
                        <a href="{{ $task['href'] }}" wire:navigate class="flex items-center gap-3 rounded-lg border border-zinc-200 px-3 py-2.5 hover:border-zinc-300 hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800">
                            <flux:icon :icon="$task['icon']" variant="mini" class="text-zinc-400" />
                            <span class="font-semibold tabular-nums">{{ $task['count'] }}</span>
                            <span class="text-sm text-zinc-600 dark:text-zinc-400">{{ $task['label'] }}</span>
                            <flux:icon.chevron-right variant="micro" class="ms-auto text-zinc-400" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </flux:card>

    {{-- Indicadores --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach($kpis as $kpi)
            <flux:card>
                <flux:text>{{ $kpi['label'] }}</flux:text>
                <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $kpi['value'] }}</p>
                @if($kpi['change'] !== null)
                    <flux:text size="sm" :class="\Illuminate\Support\Arr::toCssClasses(['mt-1 flex items-center gap-1', 'text-green-700' => $kpi['change'] >= 0, 'text-red-600' => $kpi['change'] < 0])">
                        <flux:icon :icon="$kpi['change'] >= 0 ? 'arrow-trending-up' : 'arrow-trending-down'" variant="micro" />
                        {{ $kpi['change'] > 0 ? '+' : '' }}{{ $kpi['change'] }}% vs. mismo período del mes pasado
                    </flux:text>
                @endif
            </flux:card>
        @endforeach
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <flux:card class="xl:col-span-2">
            <div class="flex items-center justify-between">
                <flux:heading>Ventas de los últimos 30 días</flux:heading>
                <flux:button size="sm" variant="ghost" :href="route('reports.sales')" wire:navigate icon-trailing="arrow-right">Reporte</flux:button>
            </div>
            <flux:chart :value="$series" class="mt-4 aspect-[3/1]">
                <flux:chart.svg>
                    <flux:chart.line field="total" class="text-brand-600 dark:text-brand-400" />
                    <flux:chart.area field="total" class="text-brand-600/10 dark:text-brand-400/10" />
                    <flux:chart.axis axis="x" field="date" :format="['month' => 'short', 'day' => 'numeric']">
                        <flux:chart.axis.tick />
                        <flux:chart.axis.line />
                    </flux:chart.axis>
                    <flux:chart.axis axis="y" :format="['notation' => 'compact']">
                        <flux:chart.axis.grid />
                        <flux:chart.axis.tick />
                    </flux:chart.axis>
                    <flux:chart.cursor />
                </flux:chart.svg>
                <flux:chart.tooltip>
                    <flux:chart.tooltip.heading field="date" :format="['weekday' => 'short', 'month' => 'long', 'day' => 'numeric']" />
                    <flux:chart.tooltip.value field="total" label="Ventas" :format="['style' => 'currency', 'currency' => 'DOP']" />
                    <flux:chart.tooltip.value field="orders" label="Pedidos" />
                </flux:chart.tooltip>
            </flux:chart>
        </flux:card>

        <flux:card>
            <flux:heading>Más vendidos del mes</flux:heading>
            <ol class="mt-3 space-y-3">
                @forelse($topProducts as $product)
                    <li class="flex items-center gap-3">
                        <span class="w-4 text-sm text-zinc-400 tabular-nums">{{ $loop->iteration }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium">{{ $product->name }}</p>
                            <p class="text-xs text-zinc-500">{{ number_format($product->units) }} unidades</p>
                        </div>
                        <span class="text-sm font-medium tabular-nums">RD$ {{ number_format($product->total, 0) }}</span>
                    </li>
                @empty
                    <flux:text>Aún no hay ventas este mes.</flux:text>
                @endforelse
            </ol>
        </flux:card>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <flux:card class="xl:col-span-2">
            <div class="mb-2 flex items-center justify-between">
                <flux:heading>Pedidos recientes</flux:heading>
                <flux:button size="sm" variant="ghost" :href="route('orders.index', ['view' => 'list'])" wire:navigate icon-trailing="arrow-right">Ver todos</flux:button>
            </div>
            <flux:table>
                <flux:table.rows>
                    @foreach($recentOrders as $order)
                        <flux:table.row>
                            <flux:table.cell>
                                <a href="{{ route('orders.view', $order->id) }}" wire:navigate class="font-medium hover:underline">{{ $order->order_number }}</a>
                                <span class="block text-xs text-zinc-500">{{ $order->employee?->name }}</span>
                            </flux:table.cell>
                            <flux:table.cell class="text-zinc-500">{{ $order->created_at->diffForHumans() }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">RD$ {{ number_format($order->total, 2) }}</flux:table.cell>
                            <flux:table.cell align="end"><flux:badge size="sm" :color="$order->getStatusColor()">{{ $order->getStatusText() }}</flux:badge></flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>

        <flux:card>
            <flux:heading>Existencia baja</flux:heading>
            <ul class="mt-3 space-y-2">
                @forelse($lowStock as $product)
                    <li class="flex items-center justify-between gap-3 text-sm">
                        <a href="{{ route('products.edit', $product) }}" wire:navigate class="truncate hover:underline">{{ $product->name }}</a>
                        <flux:badge size="sm" :color="$product->stock <= 0 ? 'red' : 'amber'">{{ $product->stock <= 0 ? 'Agotado' : $product->stock }}</flux:badge>
                    </li>
                @empty
                    <flux:text>Sin alertas. Activa "Controlar existencia" en los productos para recibirlas.</flux:text>
                @endforelse
            </ul>
        </flux:card>
    </div>
</div>
