<?php

namespace Database\Seeders;

use App\Models\StoreConfig;
use Illuminate\Database\Seeder;

class StoreConfigSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        StoreConfig::create([
            'is_open' => true,
            'max_order_amount' => null,
            'purchase_limit_period' => 'order',
            'max_installments' => 1,
        ]);

        $this->command->info('Configuración de la tienda creada exitosamente.');
    }
}
