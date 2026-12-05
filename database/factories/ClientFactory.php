<?php

namespace Database\Factories;

use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Client> */
class ClientFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Dinas Contoh '.fake()->unique()->numberBetween(1, 99999),
            'kind' => 'instansi',
            'city' => 'Yogyakarta',
            'is_active' => true,
        ];
    }
}
