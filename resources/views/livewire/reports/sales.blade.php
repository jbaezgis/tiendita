<?php

use App\Exports\ProductsSalesExport;
use App\Services\Reports\SalesReport;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Ventas del período: totales con base e ITBIS, tendencia y desgloses por producto,
 * categoría, marca, empresa y tratamiento de ITBIS.
 */
new #[Layout('components.layouts.app')] class extends Component {
    /** @var array{start?: ?string, end?: ?string} */
    public array $range = [];

    #[Url(except: 'products')]
    public string $tab = 'products';

    public string $productSearch = '';

    public function mount(): void
    {
        $this->range = ['start' => now()->startOfMonth()->format('Y-m-d'), 'end' => now()->format('Y-m-d')];
    }

    public function updatedRange(): void
    {
        unset($this->report);
    }

    #[Computed]
    public function report(): SalesReport
    {
        return SalesReport::forRange($this->range['start'] ?? null, $this->range['end'] ?? null);
    }

    #[Computed]
    public function totals(): array
    {
        return $this->report->totals();
    }

    #[Computed]
    public function previousTotals(): array
    {
        return $this->report->previous()->totals();
    }

    public function export()
    {
        return Excel::download(new ProductsSalesExport($this->report), 'ventas-por-producto-'.$this->report->from->format('Y-m-d').'-a-'.$this->report->to->format('Y-m-d').'.xlsx');
    }

    public function with(): array
    {
        $rows = match ($this->tab) {
            'categories' => $this->report->byCategory(),
            'brands' => $this->report->byBrand(),
            'companies' => $this->report->byCompany(),
            default => $this->report->byProduct()->when($this->productSearch, fn ($rows) => $rows->filter(
                fn ($row) => str_contains(mb_strtolower($row->name.' '.$row->code), mb_strtolower($this->productSearch))
            )),
        };

        return [
            'rows' => $rows,
            'maxTotal' => (float) ($rows->max('total') ?: 1),
            'series' => $this->report->series(),
            'monthly' => $this->report->from->diffInDays($this->report->to) > 92,
            'taxes' => $this->report->byTaxType(),
        ];
    }
}; ?>

@php
    $change = fn (float $current, float $previous) => $previous > 0 ? round(($current - $previous) / $previous * 100) : null;
    $salesChange = $change($this->totals['total'], $this->previousTotals['total']);
@endphp

<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Reporte de ventas</flux:heading>
            <flux:text class="mt-1">Pedidos aprobados, listos y entregados. Los pendientes, rechazados y cancelados no cuentan como venta.</flux:text>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <flux:date-picker wire:model.live="range" mode="range" with-presets class="w-72" />
            <flux:button icon="arrow-down-tray" wire:click="export">Excel</flux:button>
        </div>
    </div>

    {{-- Totales --}}
    <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-5">
        <flux:card class="col-span-2 lg:col-span-1">
            <flux:text>Ventas (ITBIS incl.)</flux:text>
            <p class="mt-1 text-2xl font-semibold tabular-nums">RD$ {{ number_format($this->totals['total'], 2) }}</p>
            @if($salesChange !== null)
                <flux:text size="sm" :class="\Illuminate\Support\Arr::toCssClasses(['mt-1 flex items-center gap-1', 'text-green-700' => $salesChange >= 0, 'text-red-600' => $salesChange < 0])">
                    <flux:icon :icon="$salesChange >= 0 ? 'arrow-trending-up' : 'arrow-trending-down'" variant="micro" />
                    {{ $salesChange > 0 ? '+' : '' }}{{ $salesChange }}% vs. período anterior
                </flux:text>
            @endif
        </flux:card>
        <flux:card>
            <flux:text>Base sin ITBIS</flux:text>
            <p class="mt-1 text-xl font-semibold tabular-nums">RD$ {{ number_format($this->totals['subtotal'], 2) }}</p>
        </flux:card>
        <flux:card>
            <flux:text>ITBIS</flux:text>
            <p class="mt-1 text-xl font-semibold tabular-nums">RD$ {{ number_format($this->totals['tax'], 2) }}</p>
        </flux:card>
        <flux:card>
            <flux:text>Pedidos · compradores</flux:text>
            <p class="mt-1 text-xl font-semibold tabular-nums">{{ number_format($this->totals['orders']) }} · {{ number_format($this->totals['buyers']) }}</p>
            <flux:text size="sm">Ticket promedio RD$ {{ number_format($this->totals['average'], 2) }}</flux:text>
        </flux:card>
        <flux:card>
            <flux:text>Margen</flux:text>
            <p class="mt-1 text-xl font-semibold tabular-nums">{{ $this->totals['margin'] !== null ? $this->totals['margin'].'%' : '—' }}</p>
            @if($this->totals['uncostedLines'] > 0)
                <flux:text size="sm">{{ $this->totals['uncostedLines'] }} líneas sin costo registrado</flux:text>
            @endif
        </flux:card>
    </div>

    <div class="mb-6 grid gap-6 xl:grid-cols-3">
        {{-- Tendencia --}}
        <flux:card class="xl:col-span-2">
            <flux:heading>Ventas por {{ $monthly ? 'mes' : 'día' }}</flux:heading>
            <flux:chart :value="$series" class="mt-4 aspect-[3/1]">
                <flux:chart.svg>
                    <flux:chart.bar field="total" class="text-brand-600 dark:text-brand-400" radius="4" />
                    <flux:chart.axis axis="x" field="date" :format="$monthly ? ['month' => 'short', 'year' => '2-digit'] : ['month' => 'short', 'day' => 'numeric']">
                        <flux:chart.axis.tick />
                        <flux:chart.axis.line />
                    </flux:chart.axis>
                    <flux:chart.axis axis="y" :format="['notation' => 'compact']">
                        <flux:chart.axis.grid />
                        <flux:chart.axis.tick />
                    </flux:chart.axis>
                </flux:chart.svg>
                <flux:chart.tooltip>
                    <flux:chart.tooltip.heading field="date" :format="$monthly ? ['month' => 'long', 'year' => 'numeric'] : ['weekday' => 'short', 'month' => 'long', 'day' => 'numeric', 'year' => 'numeric']" />
                    <flux:chart.tooltip.value field="total" label="Ventas" :format="['style' => 'currency', 'currency' => 'DOP']" />
                    <flux:chart.tooltip.value field="orders" label="Pedidos" />
                </flux:chart.tooltip>
            </flux:chart>
        </flux:card>

        {{-- ITBIS --}}
        <flux:card>
            <flux:heading>ITBIS por tratamiento</flux:heading>
            <flux:text size="sm">Para conciliar con las facturas emitidas por el ERP.</flux:text>
            <flux:table class="mt-3">
                <flux:table.columns>
                    <flux:table.column>Tipo</flux:table.column>
                    <flux:table.column align="end">Base</flux:table.column>
                    <flux:table.column align="end">ITBIS</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse($taxes as $tax)
                        <flux:table.row>
                            <flux:table.cell>{{ $tax['type']->label() }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ number_format($tax['base'], 2) }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ number_format($tax['tax'], 2) }}</flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row><flux:table.cell colspan="3" class="text-center text-zinc-500">Sin ventas</flux:table.cell></flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </flux:card>
    </div>

    {{-- Desglose --}}
    <flux:card>
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <flux:radio.group wire:model.live="tab" variant="segmented" size="sm">
                <flux:radio value="products" label="Productos" />
                <flux:radio value="categories" label="Categorías" />
                <flux:radio value="brands" label="Marcas" />
                <flux:radio value="companies" label="Empresas" />
            </flux:radio.group>
            @if($tab === 'products')
                <flux:input wire:model.live.debounce.300ms="productSearch" icon="magnifying-glass" size="sm" placeholder="Buscar producto" class="max-w-64" clearable />
            @endif
        </div>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ ['products' => 'Producto', 'categories' => 'Categoría', 'brands' => 'Marca', 'companies' => 'Empresa'][$tab] ?? 'Producto' }}</flux:table.column>
                <flux:table.column align="end">Unidades</flux:table.column>
                <flux:table.column align="end">Pedidos</flux:table.column>
                <flux:table.column class="w-1/4">Ventas</flux:table.column>
                <flux:table.column align="end">ITBIS</flux:table.column>
                <flux:table.column align="end">Margen</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse($rows as $row)
                    @php
                        $base = (float) $row->total - (float) $row->tax;
                        $margin = $row->cost !== null && $base > 0 ? round(($base - (float) $row->cost) / $base * 100, 1) : null;
                    @endphp
                    <flux:table.row>
                        <flux:table.cell>
                            @if($tab === 'products')
                                <span class="block max-w-80 truncate font-medium">{{ $row->name }}</span>
                                <span class="text-xs text-zinc-500">{{ collect([$row->code, $row->brand, $row->category])->filter()->implode(' · ') }}</span>
                            @else
                                <span class="font-medium">{{ $row->label }}</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ number_format($row->units) }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ number_format($row->orders) }}</flux:table.cell>
                        <flux:table.cell>
                            <div class="flex items-center gap-2">
                                <span class="h-2 rounded-full bg-brand-600 dark:bg-brand-400" style="width: {{ max(2, round((float) $row->total / $maxTotal * 100)) }}%" aria-hidden="true"></span>
                                <span class="shrink-0 font-medium tabular-nums">RD$ {{ number_format($row->total, 2) }}</span>
                            </div>
                        </flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums text-zinc-500">{{ number_format($row->tax, 2) }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $margin !== null ? $margin.'%' : '—' }}</flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="6" class="py-10 text-center text-zinc-500">No hay ventas en este período.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>
</div>
