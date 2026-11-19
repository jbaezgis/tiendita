<?php

namespace App\Console\Commands;

use App\Models\StoreConfig;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class ManageStoreStatus extends Command
{
    protected $signature = 'store:status
        {action : open|close|info}
        {--message= : Mensaje para los integrantes al cerrar}
        {--reopens-at= : Fecha de reapertura automática (YYYY-MM-DD HH:MM)}';

    protected $description = 'Abre, cierra temporalmente o muestra el estado de la tienda';

    public function handle(): int
    {
        $config = StoreConfig::getCurrentConfig();

        return match ($this->argument('action')) {
            'open' => $this->open($config),
            'close' => $this->close($config),
            'info' => $this->showStatus($config),
            default => $this->invalidAction(),
        };
    }

    private function open(StoreConfig $config): int
    {
        $config->open();
        $this->info('La tienda está abierta.');

        return self::SUCCESS;
    }

    private function close(StoreConfig $config): int
    {
        $reopensAt = null;

        if ($value = $this->option('reopens-at')) {
            try {
                $reopensAt = Carbon::createFromFormat('Y-m-d H:i', $value);
            } catch (\Throwable) {
                $this->error('La fecha de reapertura debe tener el formato YYYY-MM-DD HH:MM.');

                return self::FAILURE;
            }

            if ($reopensAt->isPast()) {
                $this->error('La fecha de reapertura debe ser futura.');

                return self::FAILURE;
            }
        }

        $config->close($this->option('message'), $reopensAt);
        $this->info('La tienda quedó cerrada temporalmente.'.($reopensAt ? " Reabre el {$reopensAt->format('d/m/Y H:i')}." : ''));

        return self::SUCCESS;
    }

    private function showStatus(StoreConfig $config): int
    {
        $this->table(['Dato', 'Valor'], [
            ['Estado', StoreConfig::isStoreOpen() ? 'Abierta' : 'Cerrada'],
            ['Mensaje de cierre', $config->closure_message ?? '—'],
            ['Reapertura automática', $config->reopens_at?->format('d/m/Y H:i') ?? '—'],
            ['Límite de compra', StoreConfig::purchaseLimitPeriodOptions()[$config->purchase_limit_period] ?? $config->purchase_limit_period],
            ['Monto máximo por pedido', $config->max_order_amount ? 'RD$ '.number_format((float) $config->max_order_amount, 2) : 'Sin máximo'],
            ['Cuotas máximas', $config->max_installments],
        ]);

        return self::SUCCESS;
    }

    private function invalidAction(): int
    {
        $this->error('Acción no válida. Usa open, close o info.');

        return self::FAILURE;
    }
}
