<?php

namespace App\Services\Reports;

use App\Enums\TaxType;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Ventas de la tienda en un período. Solo cuenta pedidos vendidos (aprobados, listos y
 * entregados) y las unidades aprobadas de cada línea; los pedidos pendientes, rechazados y
 * cancelados no son ventas.
 */
class SalesReport
{
    public function __construct(public readonly Carbon $from, public readonly Carbon $to) {}

    public static function forRange(?string $from, ?string $to): self
    {
        return new self(
            $from ? Carbon::parse($from)->startOfDay() : now()->startOfMonth(),
            $to ? Carbon::parse($to)->endOfDay() : now()->endOfDay(),
        );
    }

    /**
     * Mismo largo de período, inmediatamente anterior (para comparar).
     */
    public function previous(): self
    {
        $days = (int) $this->from->diffInDays($this->to) + 1;

        return new self($this->from->copy()->subDays($days)->startOfDay(), $this->from->copy()->subDay()->endOfDay());
    }

    public function orders(): Builder
    {
        return Order::query()->sold()->whereBetween('created_at', [$this->from, $this->to]);
    }

    public function items(): Builder
    {
        return OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.status', Order::SOLD_STATUSES)
            ->whereBetween('orders.created_at', [$this->from, $this->to])
            ->where('order_items.status', '!=', 'cancelled');
    }

    /**
     * @return array{orders: int, buyers: int, units: int, total: float, subtotal: float, tax: float, cost: ?float, margin: ?float, uncostedLines: int, average: float}
     */
    public function totals(): array
    {
        $orders = $this->orders()
            ->selectRaw('count(*) as orders, count(distinct employee_id) as buyers, coalesce(sum(total), 0) as total, coalesce(sum(subtotal), 0) as subtotal, coalesce(sum(tax_total), 0) as tax')
            ->first();

        $costs = $this->items()
            ->selectRaw('sum(coalesce(order_items.approved_quantity, order_items.quantity)) as units, sum(order_items.unit_cost * coalesce(order_items.approved_quantity, order_items.quantity)) as cost, sum(case when order_items.unit_cost is null then 0 else order_items.subtotal - order_items.tax_amount end) as costed_base, sum(case when order_items.unit_cost is null then 1 else 0 end) as uncosted')
            ->first();

        $cost = $costs->cost !== null ? (float) $costs->cost : null;
        $costedBase = (float) $costs->costed_base;

        return [
            'orders' => (int) $orders->orders,
            'buyers' => (int) $orders->buyers,
            'units' => (int) $costs->units,
            'total' => round((float) $orders->total, 2),
            'subtotal' => round((float) $orders->subtotal, 2),
            'tax' => round((float) $orders->tax, 2),
            'cost' => $cost,
            'margin' => $cost !== null && $costedBase > 0 ? round(($costedBase - $cost) / $costedBase * 100, 1) : null,
            'uncostedLines' => (int) $costs->uncosted,
            'average' => (int) $orders->orders > 0 ? round((float) $orders->total / (int) $orders->orders, 2) : 0,
        ];
    }

    /**
     * Ventas por día (o por mes si el período supera 92 días), con los días sin ventas en 0.
     *
     * @return list<array{date: string, total: float, orders: int}>
     */
    public function series(): array
    {
        $monthly = $this->from->diffInDays($this->to) > 92;
        $format = $monthly ? 'Y-m-01' : 'Y-m-d';

        $rows = $this->orders()
            ->get(['created_at', 'total'])
            ->groupBy(fn (Order $order) => $order->created_at->format($format));

        $series = [];
        $cursor = $monthly ? $this->from->copy()->startOfMonth() : $this->from->copy()->startOfDay();

        while ($cursor->lte($this->to)) {
            $key = $cursor->format($format);
            $series[] = [
                'date' => $key,
                'total' => round((float) ($rows->get($key)?->sum('total') ?? 0), 2),
                'orders' => $rows->get($key)?->count() ?? 0,
            ];
            $monthly ? $cursor->addMonth() : $cursor->addDay();
        }

        return $series;
    }

    /**
     * @return Collection<int, object{product_id: int, code: ?string, name: string, category: ?string, brand: ?string, units: int, orders: int, total: float, tax: float, cost: ?float}>
     */
    public function byProduct(): Collection
    {
        return $this->items()
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->leftJoin('product_categories', 'product_categories.id', '=', 'products.product_category_id')
            ->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
            ->groupBy('order_items.product_id', 'products.code', 'products.name', 'product_categories.name', 'brands.name')
            ->selectRaw('order_items.product_id, products.code, coalesce(max(order_items.product_name), products.name) as name, product_categories.name as category, brands.name as brand')
            ->selectRaw($this->aggregates())
            ->orderByDesc('total')
            ->get();
    }

    /**
     * @return Collection<int, object{label: ?string, units: int, orders: int, total: float, tax: float, cost: ?float}>
     */
    public function byCategory(): Collection
    {
        return $this->groupedBy('product_categories', 'products.product_category_id', 'Sin categoría');
    }

    public function byBrand(): Collection
    {
        return $this->groupedBy('brands', 'products.brand_id', 'Sin marca');
    }

    public function byCompany(): Collection
    {
        return $this->items()
            ->join('employees', 'employees.id', '=', 'orders.employee_id')
            ->leftJoin('companies', 'companies.id', '=', 'employees.company_id')
            ->groupBy('companies.name')
            ->selectRaw("coalesce(companies.name, 'Sin empresa') as label")
            ->selectRaw($this->aggregates())
            ->orderByDesc('total')
            ->get();
    }

    /**
     * Base, ITBIS y total por tratamiento fiscal (para conciliar con las facturas del ERP).
     *
     * @return Collection<int, array{type: TaxType, base: float, tax: float, total: float}>
     */
    public function byTaxType(): Collection
    {
        return $this->items()
            ->groupBy('order_items.tax_type')
            ->selectRaw('order_items.tax_type, sum(order_items.subtotal - order_items.tax_amount) as base, sum(order_items.tax_amount) as tax, sum(order_items.subtotal) as total')
            ->get()
            ->map(fn ($row) => [
                'type' => $row->tax_type ?? TaxType::Itbis18,
                'base' => round((float) $row->base, 2),
                'tax' => round((float) $row->tax, 2),
                'total' => round((float) $row->total, 2),
            ])
            ->sortByDesc('total')
            ->values();
    }

    private function groupedBy(string $table, string $foreignKey, string $fallback): Collection
    {
        return $this->items()
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->leftJoin($table, "{$table}.id", '=', $foreignKey)
            ->groupBy("{$table}.name")
            ->selectRaw("coalesce({$table}.name, ?) as label", [$fallback])
            ->selectRaw($this->aggregates())
            ->orderByDesc('total')
            ->get();
    }

    private function aggregates(): string
    {
        return implode(', ', [
            'sum(coalesce(order_items.approved_quantity, order_items.quantity)) as units',
            'count(distinct order_items.order_id) as orders',
            'sum(order_items.subtotal) as total',
            'sum(order_items.tax_amount) as tax',
            'sum(order_items.unit_cost * coalesce(order_items.approved_quantity, order_items.quantity)) as cost',
        ]);
    }
}
