<?php

namespace Database\Factories;

use App\Enums\ProjectStatus;
use App\Enums\TaxMode;
use App\Models\Client;
use App\Models\Company;
use App\Models\Project;
use App\Models\ProjectItem;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Synthetic projects for tests. Numbers use the `T` prefix so they never collide with numbers drawn from the counter.
 *
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'number' => 'T-'.Str::upper(Str::random(10)),
            'client_id' => Client::factory(),
            'title' => 'Pekerjaan Contoh '.fake()->numberBetween(1, 99999),
            'channel' => 'reguler',
            'tax_mode' => TaxMode::None,
            'status' => ProjectStatus::Quotation,
            'client_uuid' => (string) Str::uuid(),
            'facts' => [],
        ];
    }

    /** A running project with a recorded SPK. */
    public function active(): static
    {
        return $this->state(fn () => [
            'status' => ProjectStatus::Active,
            'client_order_kind' => 'spk',
            'client_order_number' => 'SPK/T/001',
            'client_order_date' => '2026-01-05',
            'order_recorded_at' => now(),
        ]);
    }

    /**
     * Adds lines: each [name, quantity, unit price] or [name, quantity, unit price, kind].
     *
     * @param  list<array{0: string, 1: string, 2: int, 3?: string}>  $lines
     */
    public function withItems(array $lines): static
    {
        return $this->afterCreating(function (Project $project) use ($lines): void {
            foreach ($lines as $i => $line) {
                $item = new ProjectItem(['position' => $i + 1, 'kind' => $line[3] ?? 'goods', 'name' => $line[0],
                    'quantity' => $line[1], 'unit' => 'pcs', 'unit_price' => $line[2]]);
                $item->forceFill(['company_id' => $project->company_id, 'project_id' => $project->id])->save();
            }
        });
    }
}
