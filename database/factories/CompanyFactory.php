<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Synthetic issuing companies.
 *
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'legal_name' => 'CV '.fake()->unique()->lastName().' Contoh',
            'code' => fake()->unique()->regexify('[A-Z][A-Z0-9]{2,4}'),
            'city' => 'Yogyakarta',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
