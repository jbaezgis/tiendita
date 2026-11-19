<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Entrada del historial de un pedido (creado, aprobado, listo, entregado, rechazado, cancelado...).
 */
class OrderEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'order_id',
        'user_id',
        'type',
        'note',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, array{label: string, icon: string, color: string}>
     */
    public static function types(): array
    {
        return [
            'created' => ['label' => 'Pedido creado', 'icon' => 'shopping-cart', 'color' => 'zinc'],
            'approved' => ['label' => 'Aprobado', 'icon' => 'check', 'color' => 'green'],
            'ready' => ['label' => 'Listo para entregar', 'icon' => 'archive-box', 'color' => 'blue'],
            'delivered' => ['label' => 'Entregado', 'icon' => 'truck', 'color' => 'indigo'],
            'rejected' => ['label' => 'Rechazado', 'icon' => 'x-mark', 'color' => 'red'],
            'cancelled' => ['label' => 'Cancelado', 'icon' => 'no-symbol', 'color' => 'zinc'],
            'payroll_reported' => ['label' => 'Enviado a nómina', 'icon' => 'banknotes', 'color' => 'amber'],
            'note' => ['label' => 'Nota', 'icon' => 'chat-bubble-left', 'color' => 'zinc'],
        ];
    }

    /**
     * @return array{label: string, icon: string, color: string}
     */
    public function meta(): array
    {
        return self::types()[$this->type] ?? ['label' => ucfirst($this->type), 'icon' => 'information-circle', 'color' => 'zinc'];
    }
}
