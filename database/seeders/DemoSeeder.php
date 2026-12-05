<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Synthetic demo data for the Codespace and CI (docs/07-DEPLOYMENT.md, AGENTS.md: synthetic data only).
 * Refuses to run in production. The password comes from DEMO_PASSWORD, or is generated and printed once.
 * Later slices add their synthetic companies, clients, products and projects here.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder menolak berjalan di production.');
        }

        $password = (string) (env('DEMO_PASSWORD') ?: Str::password(16, symbols: false));

        User::query()->updateOrCreate(
            ['email' => 'owner1@example.test'],
            ['name' => 'Owner Demo', 'password' => Hash::make($password)],
        );

        $this->command?->info('Akun demo (sintetis): owner1@example.test');
        if (! env('DEMO_PASSWORD')) {
            $this->command?->warn("Kata sandi: {$password}");
        }
    }
}
