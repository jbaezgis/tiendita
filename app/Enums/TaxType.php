<?php

namespace App\Enums;

/**
 * Tratamiento de ITBIS de un producto (Ley 253-12, RD).
 */
enum TaxType: string
{
    case Itbis18 = 'itbis_18';
    case Itbis16 = 'itbis_16';
    case Exempt = 'exento';

    public function rate(): float
    {
        return match ($this) {
            self::Itbis18 => 0.18,
            self::Itbis16 => 0.16,
            self::Exempt => 0.0,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Itbis18 => 'ITBIS 18%',
            self::Itbis16 => 'ITBIS 16%',
            self::Exempt => 'Exento',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $type) => [$type->value => $type->label()])
            ->all();
    }
}
