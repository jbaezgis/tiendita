<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cada categoría define qué datos de ficha técnica piden sus productos
 * (p. ej. el café pide tipo y compatibilidad; un bolígrafo, color de tinta y punta).
 */
return new class extends Migration
{
    /**
     * @var array<string, list<string>>
     */
    private array $defaults = [
        'Bolígrafos' => ['Color de tinta', 'Punta', 'Unidades por paquete'],
        'Lápices' => ['Tipo', 'Colores', 'Unidades por paquete'],
        'Marcadores / Resaltadores' => ['Color', 'Punta', 'Unidades por paquete'],
        'Cuadernos' => ['Tipo de encuadernación', 'Tamaño', 'Páginas', 'Rayado'],
        'Libretas' => ['Tamaño', 'Color de hoja', 'Hojas'],
        'Pegamento' => ['Contenido neto', 'Uso'],
        'Rasuradoras' => ['Número de hojas', 'Unidades por paquete', 'Uso'],
        'Acondicionadores' => ['Contenido neto', 'Tipo de cabello', 'Registro sanitario'],
        'Champú' => ['Contenido neto', 'Tipo de cabello', 'Registro sanitario'],
        'Cafe Borbone' => ['Tipo (grano, molido, cápsula)', 'Compatibilidad', 'Intensidad', 'Contenido neto', 'Registro sanitario', 'País de origen'],
        'Chocolate' => ['Contenido neto', 'Ingredientes', 'Alérgenos', 'Registro sanitario'],
        'Cocoa Amarga' => ['Contenido neto', 'Ingredientes', 'Alérgenos', 'Registro sanitario'],
        'Cocoa Dulce' => ['Contenido neto', 'Ingredientes', 'Alérgenos', 'Registro sanitario'],
    ];

    public function up(): void
    {
        Schema::table('product_categories', function (Blueprint $table) {
            $table->json('specification_fields')->nullable()->after('description');
        });

        foreach ($this->defaults as $name => $fields) {
            DB::table('product_categories')->where('name', $name)->update(['specification_fields' => json_encode($fields)]);
        }
    }

    public function down(): void
    {
        Schema::table('product_categories', function (Blueprint $table) {
            $table->dropColumn('specification_fields');
        });
    }
};
