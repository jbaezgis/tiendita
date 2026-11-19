<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Pedido de un integrante.
 *
 * Flujo: pending → approved → ready → delivered. Desde pending se puede rechazar; un pedido
 * pendiente, aprobado o listo se puede cancelar. Al aprobar se descuenta la existencia de los
 * productos con inventario y se repone si el pedido aprobado se cancela.
 *
 * `subtotal` es la base sin ITBIS, `tax_total` el ITBIS y `total` lo que paga el integrante.
 */
class Order extends Model
{
    use HasFactory;

    /**
     * Estados que cuentan como venta (para reportes, nómina y límites).
     */
    public const SOLD_STATUSES = ['approved', 'ready', 'delivered'];

    /**
     * Estados en que el pedido sigue abierto e impide al integrante crear otro.
     */
    public const OPEN_STATUSES = ['pending'];

    protected $fillable = [
        'order_number',
        'employee_id',
        'category_id',
        'order_date',
        'subtotal',
        'tax_total',
        'total',
        'cost_total',
        'installments',
        'payroll_authorized_at',
        'payroll_reported_at',
        'invoice_reference',
        'status',
        'priority',
        'notes',
        'admin_notes',
        'rejection_reason',
        'approved_by',
        'approved_at',
        'ready_at',
        'delivered_at',
        'delivered_by',
        'cancelled_at',
        'rejected_by',
        'rejected_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'approved_at' => 'datetime',
            'ready_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'rejected_at' => 'datetime',
            'payroll_authorized_at' => 'datetime',
            'payroll_reported_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'cost_total' => 'decimal:2',
            'installments' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $order->order_number ??= self::generateOrderNumber();
            $order->created_by ??= auth()->id();
        });

        static::updating(function (Order $order) {
            $order->updated_by = auth()->id() ?? $order->updated_by;
        });
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function deliverer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivered_by');
    }

    public function scopeSold(Builder $query): void
    {
        $query->whereIn('status', self::SOLD_STATUSES);
    }

    /**
     * Filtros comunes del admin (listado, exportación y reportes).
     *
     * @param  array{search?: ?string, status?: ?string, company?: int|string|null, from?: ?string, to?: ?string}  $filters
     */
    public function scopeFiltered(Builder $query, array $filters): void
    {
        $query
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->where('order_number', 'like', "%{$search}%")
                        ->orWhere('invoice_reference', 'like', "%{$search}%")
                        ->orWhereHas('employee', function (Builder $employee) use ($search) {
                            $digits = preg_replace('/\D/', '', $search);

                            $employee->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%")
                                ->when(strlen($digits) >= 3, fn (Builder $query) => $query->orWhere('cedula', 'like', "%{$digits}%"));
                        });
                });
            })
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $status === 'sold'
                ? $query->sold()
                : $query->where('status', $status))
            ->when($filters['company'] ?? null, fn (Builder $query, $company) => $query->whereHas('employee', fn (Builder $employee) => $employee->where('company_id', $company)))
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where('created_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where('created_at', '<=', Carbon::parse($to)->endOfDay()));
    }

    public static function generateOrderNumber(): string
    {
        $prefix = 'ORD'.now()->format('Y');

        $lastNumber = self::where('order_number', 'like', $prefix.'%')
            ->orderByDesc('order_number')
            ->value('order_number');

        $sequence = $lastNumber ? (int) substr($lastNumber, strlen($prefix)) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    public function canBeApproved(): bool
    {
        return $this->status === 'pending';
    }

    public function canBeRejected(): bool
    {
        return $this->status === 'pending';
    }

    public function canBeMarkedReady(): bool
    {
        return $this->status === 'approved';
    }

    public function canBeDelivered(): bool
    {
        return in_array($this->status, ['approved', 'ready'], true);
    }

    public function canBeCancelled(): bool
    {
        return in_array($this->status, ['pending', 'approved', 'ready'], true);
    }

    /**
     * Aprueba el pedido. `$approvedQuantities` (item_id => cantidad) permite aprobar menos
     * unidades de las pedidas, por ejemplo cuando no hay suficiente existencia; una línea en 0
     * queda cancelada. Recalcula los totales y descuenta el inventario.
     *
     * @param  array<int, int>  $approvedQuantities
     */
    public function approve(User $approver, array $approvedQuantities = [], ?string $note = null): void
    {
        $this->ensureTransitionAllowed($this->canBeApproved(), 'aprobar');

        DB::transaction(function () use ($approver, $approvedQuantities, $note) {
            $items = $this->items()->with('product')->lockForUpdate()->get();

            foreach ($items as $item) {
                $quantity = max(0, min($item->quantity, (int) ($approvedQuantities[$item->id] ?? $item->quantity)));
                $product = $item->product;

                if ($quantity > 0 && $product?->track_inventory) {
                    $product = Product::lockForUpdate()->find($product->id);

                    if ($product->stock < $quantity) {
                        throw new InvalidArgumentException("No hay existencia suficiente de {$item->product_name}: quedan {$product->stock}.");
                    }

                    $product->decrement('stock', $quantity);
                }

                $item->approve($quantity);
            }

            $this->recalculateTotals();

            $this->update([
                'status' => 'approved',
                'approved_by' => $approver->id,
                'approved_at' => now(),
            ]);

            $this->recordEvent('approved', $approver, $note ?? $this->adjustmentNote($items));
        });
    }

    public function markReady(User $user): void
    {
        $this->ensureTransitionAllowed($this->canBeMarkedReady(), 'marcar como listo');

        $this->update(['status' => 'ready', 'ready_at' => now()]);
        $this->recordEvent('ready', $user);
    }

    public function deliver(User $user, ?string $invoiceReference = null): void
    {
        $this->ensureTransitionAllowed($this->canBeDelivered(), 'entregar');

        DB::transaction(function () use ($user, $invoiceReference) {
            foreach ($this->items as $item) {
                $item->deliver($item->approved_quantity ?? $item->quantity);
            }

            $this->update([
                'status' => 'delivered',
                'delivered_at' => now(),
                'delivered_by' => $user->id,
                'invoice_reference' => $invoiceReference ?: $this->invoice_reference,
            ]);

            $this->recordEvent('delivered', $user, $invoiceReference ? "Factura ERP: {$invoiceReference}" : null);
        });
    }

    public function reject(User $rejector, string $reason): void
    {
        $this->ensureTransitionAllowed($this->canBeRejected(), 'rechazar');

        DB::transaction(function () use ($rejector, $reason) {
            $this->items()->update(['status' => 'cancelled']);

            $this->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'rejected_by' => $rejector->id,
                'rejected_at' => now(),
            ]);

            $this->recordEvent('rejected', $rejector, $reason);
        });
    }

    /**
     * Cancela el pedido. Si ya estaba aprobado, devuelve las unidades al inventario.
     */
    public function cancel(?User $user = null, ?string $reason = null): void
    {
        $this->ensureTransitionAllowed($this->canBeCancelled(), 'cancelar');

        DB::transaction(function () use ($user, $reason) {
            if (in_array($this->status, ['approved', 'ready'], true)) {
                foreach ($this->items()->with('product')->get() as $item) {
                    if ($item->product?->track_inventory && $item->approved_quantity > 0) {
                        $item->product->increment('stock', $item->approved_quantity);
                    }
                }
            }

            $this->items()->update(['status' => 'cancelled']);
            $this->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            $this->recordEvent('cancelled', $user, $reason);
        });
    }

    public function recordEvent(string $type, ?User $user = null, ?string $note = null): OrderEvent
    {
        return $this->events()->create([
            'type' => $type,
            'user_id' => $user?->id,
            'note' => $note,
        ]);
    }

    /**
     * Recalcula base, ITBIS, total y costo a partir de las cantidades vigentes de cada línea.
     */
    public function recalculateTotals(): void
    {
        $items = $this->items()->get();

        $this->forceFill([
            'total' => round($items->sum('subtotal'), 2),
            'tax_total' => round($items->sum('tax_amount'), 2),
            'cost_total' => $items->contains(fn (OrderItem $item) => $item->unit_cost === null)
                ? null
                : round($items->sum(fn (OrderItem $item) => $item->unit_cost * $item->effectiveQuantity()), 2),
        ]);

        $this->subtotal = round($this->total - $this->tax_total, 2);
        $this->save();
    }

    public function getTotalQuantity(): int
    {
        return (int) $this->items->sum(fn (OrderItem $item) => $item->effectiveQuantity());
    }

    public function installmentAmount(): float
    {
        return round((float) $this->total / max(1, $this->installments), 2);
    }

    public function isWithinPurchaseLimit(): bool
    {
        if (! $this->category) {
            return true;
        }

        return $this->total <= $this->category->purchase_limit;
    }

    /**
     * @return array<string, string>
     */
    public static function getStatusOptions(): array
    {
        return [
            'pending' => 'Pendiente',
            'approved' => 'Aprobado',
            'ready' => 'Listo para entregar',
            'delivered' => 'Entregado',
            'rejected' => 'Rechazado',
            'cancelled' => 'Cancelado',
        ];
    }

    public function getStatusColor(): string
    {
        return self::statusColor($this->status);
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'pending' => 'amber',
            'approved' => 'green',
            'ready' => 'sky',
            'delivered' => 'indigo',
            'rejected' => 'red',
            default => 'zinc',
        };
    }

    public function getStatusText(): string
    {
        return self::getStatusOptions()[$this->status] ?? 'Desconocido';
    }

    private function ensureTransitionAllowed(bool $allowed, string $action): void
    {
        if (! $allowed) {
            throw new InvalidArgumentException("No se puede {$action} un pedido en estado {$this->getStatusText()}.");
        }
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     */
    private function adjustmentNote($items): ?string
    {
        $adjusted = $items->filter(fn (OrderItem $item) => $item->approved_quantity !== $item->quantity);

        if ($adjusted->isEmpty()) {
            return null;
        }

        return 'Cantidades ajustadas: '.$adjusted
            ->map(fn (OrderItem $item) => "{$item->product_name} {$item->quantity} → {$item->approved_quantity}")
            ->implode('; ');
    }
}
