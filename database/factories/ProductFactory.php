<?php

namespace Database\Factories;

use App\Enums\TaxType;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('PCO######'),
            'name' => fake()->words(3, true),
            'price' => fake()->randomFloat(2, 20, 500),
            'cost' => null,
            'tax_type' => TaxType::Itbis18,
            'price_includes_tax' => true,
            'track_inventory' => false,
            'stock' => 0,
            'min_stock' => 0,
            'product_category_id' => ProductCategory::factory(),
            'is_active' => true,
        ];
    }

    public function withStock(int $stock, int $minStock = 0): static
    {
        return $this->state(fn () => ['track_inventory' => true, 'stock' => $stock, 'min_stock' => $minStock]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
