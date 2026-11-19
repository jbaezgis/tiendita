<?php

namespace App\Models;

use App\Enums\TaxType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Línea de un pedido. Guarda una copia del nombre, precio final (ITBIS incluido), costo e ITBIS
 * del producto al momento del pedido, para que los cambios posteriores del catálogo no alteren
 * el historial.
 *
 * `quantity` es lo que pidió el integrante; `approved_quantity`, lo aprobado (puede ser menor).
 */
class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'product_id',
        'product_name',
        'quantity',
        'approved_quantity',
        'delivered_quantity',
        'price',
        'unit_cost',
        'tax_type',
        'tax_rate',
        'tax_amount',
        'subtotal',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'tax_type' => TaxType::class,
            'tax_rate' => 'decimal:4',
            'tax_amount' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'quantity' => 'integer',
            'approved_quantity' => 'integer',
            'delivered_quantity' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Atributos de una línea nueva a partir del producto.
     *
     * @return array<string, mixed>
     */
    public static function attributesFor(Product $product, int $quantity): array
    {
        $price = $product->finalPrice();

        return [
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => $quantity,
            'price' => $price,
            'unit_cost' => $product->cost,
            'tax_type' => $product->tax_type ?? TaxType::Itbis18,
            'tax_rate' => $product->taxRate(),
            'subtotal' => round($price * $quantity, 2),
            'tax_amount' => self::taxIncludedIn(round($price * $quantity, 2), $product->taxRate()),
            'status' => 'pending',
        ];
    }

    public static function taxIncludedIn(float $amount, float $rate): float
    {
        return round($amount - $amount / (1 + $rate), 2);
    }

    /**
     * Unidades vigentes: las aprobadas si ya se revisó la línea, si no las pedidas.
     */
    public function effectiveQuantity(): int
    {
        return $this->approved_quantity ?? $this->quantity;
    }

    public function approve(int $approvedQuantity): void
    {
        $subtotal = round((float) $this->price * $approvedQuantity, 2);

        $this->update([
            'approved_quantity' => $approvedQuantity,
            'subtotal' => $subtotal,
            'tax_amount' => self::taxIncludedIn($subtotal, (float) $this->tax_rate),
            'status' => $approvedQuantity > 0 ? 'approved' : 'cancelled',
        ]);
    }

    public function deliver(int $deliveredQuantity): void
    {
        if ($this->status === 'cancelled') {
            return;
        }

        $this->update([
            'delivered_quantity' => $deliveredQuantity,
            'status' => $deliveredQuantity >= $this->effectiveQuantity() ? 'delivered' : 'partial',
        ]);
    }

    public function displayName(): string
    {
        return $this->product_name ?? $this->product?->name ?? 'Producto eliminado';
    }
}
