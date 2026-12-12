<?php

namespace Database\Seeders;

use App\Backup\BackupCatalog;
use App\Backup\Volume;
use App\Domain\Numbering\NumberingGuard;
use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Http\Controllers\ProjectController;
use App\Models\BackupPackage;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\ClientUnit;
use App\Models\Company;
use App\Models\CompanyBankAccount;
use App\Models\CompanySignatory;
use App\Models\CompanyTaxSetting;
use App\Models\Product;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\Supplier;
use App\Models\User;
use App\Support\BusinessDate;
use App\Support\DataProtection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Synthetic demo data for the Codespace and CI (docs/07-DEPLOYMENT.md, AGENTS.md: synthetic data only).
 * Runs only on a disposable database (docs/10-DATA-PROTECTION.md §3). The password comes from DEMO_PASSWORD, or is generated and printed once.
 * The demo owner's 2FA secret is derived from the same password (tests/e2e/support.ts computes the codes).
 * Later slices add their synthetic clients, products and projects here.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        DataProtection::assertSyntheticAllowed();

        $password = (string) (env('DEMO_PASSWORD') ?: Str::password(16, symbols: false));

        $jaya = Company::query()->updateOrCreate(['code' => 'C001'], ['legal_name' => 'CV Contoh Jaya', 'legal_form' => 'CV', 'city' => 'Yogyakarta']);
        // PT Contoh Abadi has a complete identity and a signatory, so its Penawaran can be finalized; CV Contoh Jaya
        // keeps gaps, so its documents show *Kelengkapan* with missing data (S6).
        $abadi = Company::query()->updateOrCreate(['code' => 'C002'], [
            'legal_name' => 'PT Contoh Abadi', 'legal_form' => 'PT', 'city' => 'Sleman', 'address' => 'Jl. Contoh Industri No. 5',
            'phone' => '0274 000001', 'email' => 'kantor@abadi.example.test', 'npwp' => '012345678901000',
            'payment_terms_text' => "Harga sudah termasuk ongkos kirim dalam kota.\nPembayaran 30 hari setelah tagihan diterima.",
        ]);
        if (! CompanySignatory::query()->where('company_id', $abadi->id)->exists()) {
            $signatory = new CompanySignatory(['name' => 'Direktur Contoh', 'position' => 'Direktur', 'is_default' => true]);
            $signatory->company_id = $abadi->id;
            $signatory->save();
        }
        // A synthetic bank account for the invoices and payments of S11 (the default of PT Contoh Abadi).
        if (! CompanyBankAccount::query()->where('company_id', $abadi->id)->exists()) {
            $bank = new CompanyBankAccount(['bank_name' => 'Bank Contoh', 'account_number' => '1234567890', 'account_holder' => 'PT Contoh Abadi', 'is_default' => true]);
            $bank->company_id = $abadi->id;
            $bank->save();
        }
        // Every company starts with a non-PKP tax version, as A-CO-01 creates it; PT Contoh Abadi is PKP from 2026.
        foreach ([$jaya, $abadi] as $company) {
            CompanyTaxSetting::query()->firstOrCreate(
                ['company_id' => $company->id, 'effective_from' => Company::FIRST_TAX_DATE],
                ['is_pkp' => false, 'ppn_rate' => '0.00', 'dpp_numerator' => 1, 'dpp_denominator' => 1, 'rounding' => 'half_up'],
            );
        }
        CompanyTaxSetting::query()->firstOrCreate(
            ['company_id' => $abadi->id, 'effective_from' => '2026-01-01'],
            ['is_pkp' => true, 'ppn_rate' => '12.00', 'dpp_numerator' => 11, 'dpp_denominator' => 12, 'rounding' => 'half_up'],
        );

        User::query()->updateOrCreate(
            ['email' => 'owner1@example.test'],
            [
                'name' => 'Owner Demo',
                'password' => Hash::make($password),
                'role' => Role::Owner,
                'is_active' => true,
                'must_change_password' => false,
                'two_factor_secret' => encrypt(self::totpSecret($password)),
                'two_factor_recovery_codes' => encrypt(json_encode(Collection::times(8, fn () => Str::random(10).'-'.Str::random(10))->all())),
                'two_factor_confirmed_at' => now(),
            ],
        );

        $admin = User::query()->updateOrCreate(
            ['email' => 'admin1@example.test'],
            ['name' => 'Admin Demo', 'password' => Hash::make($password), 'role' => Role::Admin, 'is_active' => true, 'must_change_password' => false],
        );
        $admin->companies()->sync([$jaya->id, $abadi->id]);

        $this->seedMasterData();
        // A fresh demo database has an empty issuance register, while the numbering guard on the file volume survives
        // migrate:fresh and would lock finalizing (docs/02 §6.6). Synthetic data only, never production (refused above).
        if (! DB::table('document_issues')->exists()) {
            Storage::disk('local')->delete(NumberingGuard::PATH);
        }
        $this->seedProjects($owner ?? User::query()->where('email', 'owner1@example.test')->firstOrFail(), $jaya, $abadi);
        $this->seedBackups();

        $this->command?->info('Akun demo (sintetis): owner1@example.test (2FA aktif), admin1@example.test');
        if (! env('DEMO_PASSWORD')) {
            $this->command?->warn("Kata sandi: {$password}");
        }
    }

    /**
     * S20: eight verified synthetic packages on the backups volume (random bytes, not real age files), so S-76 has a history and
     * the download, the copy states and *Periksa file cadangan* can be exercised end to end. Each e2e flow takes the newest package
     * that has no copy yet, and a copy state is only ever earned once, so each of the two viewport projects has packages of its
     * own. No recovery key is seeded: the first e2e makes it in the browser, as the owner does. A database that already has a
     * package is left alone.
     */
    private function seedBackups(): void
    {
        if (BackupPackage::query()->exists()) {
            return;
        }
        Volume::ensure();
        $migration = (string) DB::table('migrations')->orderByDesc('id')->value('migration');
        foreach (['daily', 'weekly', 'monthly', 'manual', 'manual', 'manual', 'manual', 'manual'] as $index => $kind) {
            $at = CarbonImmutable::now()->subHours(3 + $index);
            $name = Volume::packageName($at, $kind);
            $content = random_bytes(96 * 1024);
            file_put_contents(Volume::packagePath($name), $content);
            chmod(Volume::packagePath($name), 0600);

            $package = new BackupPackage;
            $package->forceFill([
                'kind' => $kind,
                'state' => 'verified',
                'file_name' => $name,
                'size_bytes' => strlen($content),
                'sha256' => hash('sha256', $content),
                'recipient_fingerprint' => '0000-0000-0000-0000',
                'release' => 'demo',
                'last_migration' => $migration,
                'postgres_version' => 'PostgreSQL (demo)',
                'summary' => ['companies' => 2, 'projects' => 0, 'documents' => 0, 'stock_records' => 0, 'files' => 0],
                'created_at' => $at,
                'verified_at' => $at->addSeconds(20),
            ])->save();
            BackupCatalog::writeSidecar($package->refresh());
        }
    }

    /**
     * Synthetic clients, suppliers and products (S4): 48 products so S-53 has a second page. P000104…P000128 belong to
     * the earlier e2e specs; P000129…P000136 are reserved for the S-46/S-47 spec (S12), one set per viewport;
     * P000137…P000148 are reserved for the S14 specs (reachability, journeys, accessibility), a set per viewport.
     * P000149 is the one inactive product (S16): the label and scan specs check that it is refused, never printed.
     */
    private function seedMasterData(): void
    {
        $client = Client::query()->firstOrCreate(['name' => 'Dinas Pendidikan Kota Contoh'], ['kind' => 'instansi', 'city' => 'Yogyakarta']);
        if (! $client->units()->exists()) {
            $unit = new ClientUnit(['name' => 'SD Negeri Contoh 1', 'address' => 'Jl. Contoh Pendidikan No. 1', 'city' => 'Yogyakarta']);
            $unit->client_id = $client->id;
            $unit->save();
            $contact = new ClientContact(['name' => 'Pejabat Contoh', 'position' => 'Pejabat Pembuat Komitmen', 'nip' => '198001012005011001', 'roles' => ['ppk']]);
            $contact->client_id = $client->id;
            $contact->client_unit_id = $unit->id;
            $contact->save();
        }
        Client::query()->firstOrCreate(['name' => 'SMA Contoh Mandiri'], ['kind' => 'sekolah', 'city' => 'Sleman']);
        Supplier::query()->firstOrCreate(['name' => 'CV Pemasok Contoh'], ['address' => 'Jl. Pemasok Contoh No. 5', 'city' => 'Sleman', 'contact_name' => 'Ibu Contoh']);
        // A second supplier without an address: its PO shows *Alamat supplier* missing (docs/09 §4.9).
        Supplier::query()->firstOrCreate(['name' => 'UD Grosir Contoh'], ['city' => 'Bantul']);

        $items = [
            ['P000101', 'Kertas A4 80 g', 'rim', 58_000, null],
            ['P000102', 'Pulpen Hitam', 'pcs', 4_000, null],
            ['P000103', 'Toner Printer Laser A4', 'pcs', 450_000, '0012345678905'],
        ];
        foreach (range(4, 48) as $i) {
            $items[] = [sprintf('P%06d', 100 + $i), sprintf('Alat Tulis Contoh %02d', $i), 'pcs', 1_000 * $i, null];
        }
        foreach ($items as [$code, $name, $unit, $price, $barcode]) {
            $product = Product::query()->firstOrCreate(['code' => $code], ['name' => $name, 'unit' => $unit, 'default_price' => $price, 'kind' => 'goods', 'track_stock' => true]);
            if ($barcode !== null && ! $product->barcodes()->exists()) {
                $product->barcodes()->create(['barcode' => $barcode]);
            }
        }
        // Inactive from the start, so the default Aktif list (and its 26-row paging) is unchanged.
        Product::query()->firstOrCreate(['code' => 'P000149'], ['name' => 'Barang Nonaktif Contoh', 'unit' => 'pcs', 'default_price' => 5_000, 'kind' => 'goods', 'track_stock' => true, 'is_active' => false]);
        Product::query()->firstOrCreate(['code' => 'J000001'], ['name' => 'Jasa Pemasangan Contoh', 'unit' => 'paket', 'default_price' => 250_000, 'kind' => 'service']);
        // Generated codes continue after the seeded ones.
        DB::statement("select setval('product_code_seq', greatest((select last_value from product_code_seq), 200))");
    }

    /** Synthetic projects (S5): a quotation with goods, a running service project and one without items. */
    private function seedProjects(User $owner, Company $jaya, Company $abadi): void
    {
        if (Project::query()->exists()) {
            return;
        }
        $dinas = Client::query()->where('name', 'Dinas Pendidikan Kota Contoh')->firstOrFail();
        $sma = Client::query()->where('name', 'SMA Contoh Mandiri')->firstOrFail();
        $product = fn (string $code) => Product::query()->where('code', $code)->firstOrFail();

        $make = function (Company $company, Client $client, string $title, array $items, array $extra = []) use ($owner): Project {
            return DB::transaction(function () use ($company, $client, $title, $items, $extra, $owner) {
                $project = ProjectController::newProject($company, [
                    'client_id' => $client->id,
                    'client_unit_id' => $extra['unit'] ?? null,
                    'client_contact_id' => $extra['contact'] ?? null,
                    'title' => $title,
                    'channel' => 'reguler',
                    'client_uuid' => (string) Str::uuid(),
                ], $owner);
                foreach ($items as $i => [$p, $quantity, $price]) {
                    $item = new ProjectItem(['position' => $i + 1, 'product_id' => $p->id, 'kind' => $p->kind, 'name' => $p->name,
                        'quantity' => $quantity, 'unit' => $p->unit, 'unit_price' => $price]);
                    $item->forceFill(['company_id' => $project->company_id, 'project_id' => $project->id])->save();
                }

                return $project;
            });
        };

        $make($abadi, $dinas, 'Pengadaan ATK Semester Genap', [
            [$product('P000101'), '10', 58_000], [$product('P000102'), '48', 4_000], [$product('P000103'), '2', 450_000],
        ], ['unit' => $dinas->units()->value('id'), 'contact' => $dinas->contacts()->value('id')]);

        $running = $make($jaya, $sma, 'Pemasangan Jaringan Lab Komputer', [[$product('J000001'), '1', 250_000]]);
        $running->forceFill([
            'status' => ProjectStatus::Active,
            'client_order_kind' => 'spk',
            'client_order_number' => 'SPK/CONTOH/001',
            'client_order_date' => CarbonImmutable::parse(BusinessDate::today())->subDays(3)->toDateString(),
            'order_recorded_at' => now(),
        ])->save();

        $make($jaya, $dinas, 'Perawatan Printer Kantor', []);
    }

    /** Base32 TOTP secret derived from the demo password: synthetic, never stored in the repository. */
    public static function totpSecret(string $password): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split(hash('sha256', 'latansajogja-demo-2fa|'.$password, true)) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split(substr($bits, 0, 160), 5) as $chunk) {
            $out .= $alphabet[bindec($chunk)];
        }

        return $out;
    }
}
