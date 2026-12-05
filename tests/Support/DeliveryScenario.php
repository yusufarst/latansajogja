<?php

namespace Tests\Support;

use App\Models\Client;
use App\Models\Company;
use App\Models\CompanySignatory;
use App\Models\Product;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * A running project with synthetic goods and a service for the delivery tests (S9): a tracked laptop (2 ordered), an
 * untracked printer (1 ordered) and an installation service (1 ordered), for a company that can print its letterhead
 * and has a signatory.
 */
final class DeliveryScenario
{
    public Company $company;

    public User $owner;

    public Project $project;

    public Product $laptop;

    public Product $printer;

    public ProjectItem $laptopItem;

    public ProjectItem $printerItem;

    public ProjectItem $serviceItem;

    public static function make(string $code = 'C001'): self
    {
        $s = new self;
        $s->company = Company::factory()->create([
            'code' => $code, 'legal_name' => "CV Contoh {$code}", 'legal_form' => 'CV', 'address' => 'Jl. Contoh No. 1',
            'city' => 'Yogyakarta', 'phone' => '0274 000000', 'email' => 'kantor@example.test',
        ]);
        $signatory = new CompanySignatory(['name' => 'Penanda Contoh', 'position' => 'Direktur', 'is_default' => true]);
        $signatory->company_id = $s->company->id;
        $signatory->save();
        $s->owner = User::factory()->owner()->create();
        $s->laptop = Product::factory()->create(['name' => 'Laptop 14 inci', 'unit' => 'pcs', 'track_stock' => true]);
        $s->printer = Product::factory()->create(['name' => 'Printer Laser A4', 'unit' => 'pcs', 'track_stock' => false]);

        $client = Client::factory()->create(['name' => 'Dinas Contoh Kota', 'address' => 'Jl. Klien Contoh No. 2', 'city' => 'Yogyakarta']);
        $s->project = Project::factory()->for($s->company)->for($client)->active()->create(['title' => 'Pengadaan Laptop Contoh']);
        $s->laptopItem = self::item($s->project, 1, 'Laptop 14 inci', '2', 'goods', $s->laptop->id);
        $s->printerItem = self::item($s->project, 2, 'Printer Laser A4', '1', 'goods', $s->printer->id);
        $s->serviceItem = self::item($s->project, 3, 'Instalasi dan pelatihan', '1', 'service', null);

        return $s;
    }

    public static function item(Project $project, int $position, string $name, string $quantity, string $kind, ?int $productId): ProjectItem
    {
        $item = new ProjectItem(['position' => $position, 'kind' => $kind, 'name' => $name, 'quantity' => $quantity, 'unit' => 'pcs', 'unit_price' => 5_000_000]);
        $item->forceFill(['company_id' => $project->company_id, 'project_id' => $project->id, 'product_id' => $productId])->save();

        return $item;
    }

    /** The body of a delivery request: every line at its remainder unless given. @param array<string, mixed> $overrides */
    public function payload(array $lines = [], array $overrides = []): array
    {
        return [
            'send_date' => '2026-06-10',
            'address' => 'Fakultas Teknik, Jl. Tujuan No. 3',
            'recipient_name' => 'Bpk. Contoh',
            'notes' => 'Harap diperiksa saat diterima.',
            'client_uuid' => (string) Str::uuid(),
            'lines' => $lines ?: [
                ['project_item_id' => $this->laptopItem->id, 'quantity' => '2', 'source' => 'stock', 'serial_numbers' => 'SN-001, SN-002'],
                ['project_item_id' => $this->printerItem->id, 'quantity' => '1', 'source' => 'direct'],
            ],
            ...$overrides,
        ];
    }
}
