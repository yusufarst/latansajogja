<?php

namespace Database\Factories;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Supplier> */
class SupplierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Toko Contoh '.fake()->unique()->numberBetween(1, 99999),
            'city' => 'Sleman',
            'is_active' => true,
        ];
    }
}
