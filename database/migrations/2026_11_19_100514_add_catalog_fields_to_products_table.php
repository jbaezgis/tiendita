<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ficha completa del producto: marca, presentación, costo, ITBIS, inventario y especificaciones.
 *
 * Hasta ahora `description` guardaba el nombre del producto; pasa a `name` y `description`
 * queda libre para la descripción larga.
 */
return new class extends Migration
{
    /**
     * Palabras del nombre (o categorías) con las que se asigna la marca a los productos existentes.
     * Se aplican en orden y cada producto toma la primera marca que coincide: las reglas por
     * palabra van antes que las de categoría completa.
     *
     * @var array<string, array{keywords: list<string>, categories?: list<string>}>
     */
    private array $brandRules = [
        'BIC' => ['keywords' => ['BIC', 'evolution']],
        'OGX' => ['keywords' => ['OGX'], 'categories' => ['Acondicionadores', 'Champú']],
        'Garibaldi' => ['keywords' => ['Garibaldi']],
        'Gimoka' => ['keywords' => ['Gimoka']],
        'Borbone' => ['keywords' => ['Borbone', 'ESPRESSO', 'CREMA CLASSICA', 'MISCELA'], 'categories' => ['Cafe Borbone']],
        'Munné' => ['keywords' => [], 'categories' => ['Chocolate', 'Cocoa Amarga', 'Cocoa Dulce']],
        'Quest' => ['keywords' => ['Quest']],
        'Ibook' => ['keywords' => ['Ibook']],
        'Vivo' => ['keywords' => ['Vivo ']],
    ];

    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('name')->default('')->after('code');
            $table->foreignId('brand_id')->nullable()->after('product_category_id')->constrained()->nullOnDelete();
            $table->string('barcode', 64)->nullable()->after('code');
            $table->string('presentation')->nullable()->after('name');
            $table->decimal('cost', 10, 2)->nullable()->after('price');
            $table->string('tax_type', 20)->default('itbis_18')->after('cost');
            $table->boolean('price_includes_tax')->default(true)->after('tax_type');
            $table->boolean('track_inventory')->default(false)->after('price_includes_tax');
            $table->integer('stock')->default(0)->after('track_inventory');
            $table->unsignedInteger('min_stock')->default(0)->after('stock');
            $table->unsignedInteger('max_per_order')->nullable()->after('min_stock');
            $table->json('specifications')->nullable()->after('max_per_order');
            $table->boolean('is_featured')->default(false)->after('is_active');
        });

        DB::table('products')->update(['name' => DB::raw('TRIM(description)')]);

        Schema::table('products', function (Blueprint $table) {
            $table->text('description')->nullable()->change();
            $table->index('name');
        });

        DB::table('products')->update(['description' => null]);

        $this->assignBrands();

        // Un producto con pedidos no se puede borrar: antes el cascade eliminaba sus líneas de los pedidos históricos.
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropForeign(['product_id']);
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropForeign(['product_id']);
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
        });

        DB::table('products')->update(['description' => DB::raw('name')]);

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['name']);
            $table->dropConstrainedForeignId('brand_id');
            $table->dropColumn([
                'name', 'barcode', 'presentation', 'cost', 'tax_type', 'price_includes_tax',
                'track_inventory', 'stock', 'min_stock', 'max_per_order', 'specifications', 'is_featured',
            ]);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->text('description')->nullable(false)->change();
        });
    }

    private function assignBrands(): void
    {
        if (DB::table('products')->doesntExist()) {
            return;
        }

        $now = now();

        foreach ($this->brandRules as $brandName => $rule) {
            $brandId = DB::table('brands')->insertGetId(['name' => $brandName, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);

            $categoryIds = DB::table('product_categories')->whereIn('name', $rule['categories'] ?? [])->pluck('id');

            DB::table('products')
                ->whereNull('brand_id')
                ->where(function ($query) use ($rule, $categoryIds) {
                    foreach ($rule['keywords'] as $keyword) {
                        $query->orWhere('name', 'like', "%{$keyword}%");
                    }

                    if ($categoryIds->isNotEmpty()) {
                        $query->orWhereIn('product_category_id', $categoryIds);
                    }
                })
                ->when($rule['keywords'] === [] && $categoryIds->isEmpty(), fn ($query) => $query->whereRaw('1 = 0'))
                ->update(['brand_id' => $brandId]);
        }
    }
};
