<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => Role::Admin,
            'is_active' => true,
            'must_change_password' => false,
            'can_purchases' => true,
            'can_profit' => false,
            'can_import' => false,
            'can_reports' => false,
            'can_stock_adjust' => false,
            'version' => 1,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ];
    }

    /** An owner with confirmed 2FA, so the owner-2FA gate lets requests through. */
    public function owner(): static
    {
        return $this->state(fn () => ['role' => Role::Owner])->withTwoFactor();
    }

    /** An admin granted the given companies (default: one new active company). */
    public function admin(Company|array|null $companies = null): static
    {
        return $this->state(fn () => ['role' => Role::Admin])->afterCreating(function (User $user) use ($companies) {
            $list = $companies === null ? [Company::factory()->create()] : (is_array($companies) ? $companies : [$companies]);
            $user->companies()->sync(collect($list)->map(fn ($c) => $c instanceof Company ? $c->id : $c)->all());
        });
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    public function mustChangePassword(): static
    {
        return $this->state(fn () => ['must_change_password' => true]);
    }

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
