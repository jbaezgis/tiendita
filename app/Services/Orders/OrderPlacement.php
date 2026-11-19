<?php

namespace App\Services\Orders;

use App\Exceptions\OrderRuleViolation;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StoreConfig;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Crea pedidos aplicando todas las reglas de la tienda, tanto desde la tienda del integrante
 * como desde el admin:
 *  - tienda abierta (el admin puede crear pedidos con la tienda cerrada);
 *  - un solo pedido pendiente por integrante;
 *  - productos activos, existencia disponible y tope por pedido de cada producto;
 *  - límite de compra de la categoría salarial (por pedido o por mes) y monto máximo por pedido;
 *  - cuotas permitidas y autorización de descuento por nómina.
 */
class OrderPlacement
{
    /**
     * @param  array<int, int>  $lines  product_id => cantidad
     */
    public function place(
        Employee $employee,
        array $lines,
        User $actor,
        bool $payrollAuthorized,
        int $installments = 1,
        ?string $notes = null,
        bool $byAdmin = false,
    ): Order {
        $config = StoreConfig::getCurrentConfig();

        if (! $byAdmin && ! StoreConfig::isStoreOpen()) {
            throw new OrderRuleViolation($config->closureMessageForEmployees(), 'Tienda cerrada');
        }

        $lines = array_filter($lines, fn ($quantity) => (int) $quantity > 0);

        if ($lines === []) {
            throw new OrderRuleViolation('Agrega al menos un producto al pedido.', 'Pedido vacío');
        }

        if (! $payrollAuthorized) {
            throw new OrderRuleViolation('Se necesita la autorización del descuento por nómina para enviar el pedido.', 'Falta la autorización');
        }

        if ($installments < 1 || $installments > max(1, $config->max_installments)) {
            throw new OrderRuleViolation('La cantidad de cuotas no está permitida.', 'Cuotas no válidas');
        }

        if ($this->hasOpenOrder($employee)) {
            throw new OrderRuleViolation('Ya hay un pedido pendiente de aprobación. Debe aprobarse o cancelarse antes de crear otro.', 'Pedido pendiente');
        }

        return DB::transaction(function () use ($employee, $lines, $actor, $installments, $notes, $config) {
            $products = Product::whereIn('id', array_keys($lines))->lockForUpdate()->get()->keyBy('id');
            $items = $this->buildItems($products, $lines);
            $total = round($items->sum('subtotal'), 2);

            $category = $this->purchaseCategory($employee);
            $this->ensureWithinPurchaseLimit($employee, $category, $total, $config);

            if ($config->max_order_amount && $total > (float) $config->max_order_amount) {
                throw new OrderRuleViolation('El pedido supera el monto máximo por pedido de RD$ '.number_format((float) $config->max_order_amount, 2).'.', 'Monto máximo excedido');
            }

            $taxTotal = round($items->sum('tax_amount'), 2);

            $order = Order::create([
                'employee_id' => $employee->id,
                'category_id' => $category?->id,
                'order_date' => now()->toDateString(),
                'subtotal' => round($total - $taxTotal, 2),
                'tax_total' => $taxTotal,
                'total' => $total,
                'cost_total' => $items->contains(fn ($item) => $item['unit_cost'] === null)
                    ? null
                    : round($items->sum(fn ($item) => $item['unit_cost'] * $item['quantity']), 2),
                'installments' => $installments,
                'payroll_authorized_at' => now(),
                'notes' => $notes ?: null,
                'status' => 'pending',
                'created_by' => $actor->id,
            ]);

            $order->items()->createMany($items->all());
            $order->recordEvent('created', $actor);

            return $order;
        });
    }

    public function hasOpenOrder(Employee $employee): bool
    {
        return Order::where('employee_id', $employee->id)->whereIn('status', Order::OPEN_STATUSES)->exists();
    }

    public function purchaseCategory(Employee $employee): ?Category
    {
        return $employee->user?->category ?? $employee->category;
    }

    /**
     * Monto que el integrante ya consumió en el período del límite (0 si el límite es por pedido).
     */
    public function spentInCurrentPeriod(Employee $employee, ?StoreConfig $config = null): float
    {
        $config ??= StoreConfig::getCurrentConfig();

        if ($config->purchase_limit_period !== 'month') {
            return 0.0;
        }

        return (float) Order::where('employee_id', $employee->id)
            ->whereIn('status', [...Order::SOLD_STATUSES, ...Order::OPEN_STATUSES])
            ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->sum('total');
    }

    /**
     * Cuánto puede gastar todavía el integrante en este pedido; null si no tiene límite.
     */
    public function remainingLimit(Employee $employee): ?float
    {
        $limit = $this->purchaseCategory($employee)?->purchase_limit;

        if (! $limit) {
            return null;
        }

        return round((float) $limit - $this->spentInCurrentPeriod($employee), 2);
    }

    /**
     * @param  Collection<int, Product>  $products
     * @param  array<int, int>  $lines
     * @return Collection<int, array<string, mixed>>
     */
    private function buildItems(Collection $products, array $lines): Collection
    {
        return collect($lines)->map(function ($quantity, $productId) use ($products) {
            $quantity = (int) $quantity;
            $product = $products->get($productId);

            if (! $product || ! $product->is_active) {
                throw new OrderRuleViolation('Uno de los productos ya no está disponible. Revisa el carrito.', 'Producto no disponible');
            }

            if ($product->max_per_order && $quantity > $product->max_per_order) {
                throw new OrderRuleViolation("Solo se permiten {$product->max_per_order} unidades de {$product->name} por pedido.", 'Cantidad máxima excedida');
            }

            if ($product->track_inventory && $quantity > $product->stock) {
                throw new OrderRuleViolation($product->stock > 0
                    ? "Solo quedan {$product->stock} unidades de {$product->name}."
                    : "{$product->name} está agotado.", 'Sin existencia suficiente');
            }

            return OrderItem::attributesFor($product, $quantity);
        })->values();
    }

    private function ensureWithinPurchaseLimit(Employee $employee, ?Category $category, float $total, StoreConfig $config): void
    {
        if (! $category?->purchase_limit) {
            return;
        }

        $spent = $this->spentInCurrentPeriod($employee, $config);
        $limit = (float) $category->purchase_limit;

        if ($spent + $total <= $limit) {
            return;
        }

        $message = $config->purchase_limit_period === 'month'
            ? 'El pedido supera el límite de compra del mes (RD$ '.number_format($limit, 2).'). Disponible: RD$ '.number_format(max(0, $limit - $spent), 2).'.'
            : 'El pedido supera el límite de compra de RD$ '.number_format($limit, 2).'.';

        throw new OrderRuleViolation($message, 'Límite de compra excedido');
    }
}
