<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'kind' => 'goods',
            'code' => 'T'.fake()->unique()->numerify('######'),
            'name' => 'Barang Contoh '.fake()->unique()->numberBetween(1, 99999),
            'unit' => 'pcs',
            'default_price' => 10_000,
            'track_stock' => false,
            'is_active' => true,
        ];
    }

    public function service(): static
    {
        return $this->state(['kind' => 'service', 'unit' => 'paket', 'track_stock' => false]);
    }
}
