<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Configuración única de la tienda. La tienda está abierta todo el año; solo se cierra
 * temporalmente, con un mensaje para los integrantes y, si se indica, reapertura automática.
 */
class StoreConfig extends Model
{
    use HasFactory;

    protected $fillable = [
        'is_open',
        'closure_message',
        'reopens_at',
        'max_order_amount',
        'purchase_limit_period',
        'max_installments',
        'notes',
        'store_policies',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_open' => 'boolean',
            'reopens_at' => 'datetime',
            'max_order_amount' => 'decimal:2',
            'max_installments' => 'integer',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function purchaseLimitPeriodOptions(): array
    {
        return [
            'order' => 'Por pedido',
            'month' => 'Por mes (suma de los pedidos del mes)',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function getCurrentConfig(): self
    {
        return self::firstOrCreate([], [
            'is_open' => true,
            'max_installments' => 1,
        ]);
    }

    /**
     * Abierta, o cerrada con una fecha de reapertura que ya pasó.
     */
    public static function isStoreOpen(): bool
    {
        $config = self::getCurrentConfig();

        return $config->is_open || ($config->reopens_at !== null && $config->reopens_at->isPast());
    }

    public function close(?string $message, ?\DateTimeInterface $reopensAt, ?User $by = null): void
    {
        $this->update([
            'is_open' => false,
            'closure_message' => $message,
            'reopens_at' => $reopensAt,
            'updated_by' => $by?->id,
        ]);
    }

    public function open(?User $by = null): void
    {
        $this->update([
            'is_open' => true,
            'closure_message' => null,
            'reopens_at' => null,
            'updated_by' => $by?->id,
        ]);
    }

    public function closureMessageForEmployees(): string
    {
        $message = $this->closure_message ?: 'La tienda está cerrada temporalmente.';

        if ($this->reopens_at) {
            $message .= ' Volvemos a abrir el '.$this->reopens_at->translatedFormat('j \d\e F \a \l\a\s g:i A').'.';
        }

        return $message;
    }
}
