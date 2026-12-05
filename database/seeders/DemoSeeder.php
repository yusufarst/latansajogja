<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\ClientUnit;
use App\Models\Company;
use App\Models\CompanyTaxSetting;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Synthetic demo data for the Codespace and CI (docs/07-DEPLOYMENT.md, AGENTS.md: synthetic data only).
 * Refuses to run in production. The password comes from DEMO_PASSWORD, or is generated and printed once.
 * The demo owner's 2FA secret is derived from the same password (tests/e2e/support.ts computes the codes).
 * Later slices add their synthetic clients, products and projects here.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder menolak berjalan di production.');
        }

        $password = (string) (env('DEMO_PASSWORD') ?: Str::password(16, symbols: false));

        $jaya = Company::query()->updateOrCreate(['code' => 'C001'], ['legal_name' => 'CV Contoh Jaya', 'legal_form' => 'CV', 'city' => 'Yogyakarta']);
        $abadi = Company::query()->updateOrCreate(['code' => 'C002'], ['legal_name' => 'PT Contoh Abadi', 'legal_form' => 'PT', 'city' => 'Sleman']);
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

        $this->command?->info('Akun demo (sintetis): owner1@example.test (2FA aktif), admin1@example.test');
        if (! env('DEMO_PASSWORD')) {
            $this->command?->warn("Kata sandi: {$password}");
        }
    }

    /** Synthetic clients, suppliers and products (S4): 28 products so S-53 has a second page. */
    private function seedMasterData(): void
    {
        $client = Client::query()->firstOrCreate(['name' => 'Dinas Pendidikan Kota Contoh'], ['kind' => 'instansi', 'city' => 'Yogyakarta']);
        if (! $client->units()->exists()) {
            $unit = new ClientUnit(['name' => 'SD Negeri Contoh 1', 'city' => 'Yogyakarta']);
            $unit->client_id = $client->id;
            $unit->save();
            $contact = new ClientContact(['name' => 'Pejabat Contoh', 'position' => 'Pejabat Pembuat Komitmen', 'nip' => '198001012005011001', 'roles' => ['ppk']]);
            $contact->client_id = $client->id;
            $contact->client_unit_id = $unit->id;
            $contact->save();
        }
        Client::query()->firstOrCreate(['name' => 'SMA Contoh Mandiri'], ['kind' => 'sekolah', 'city' => 'Sleman']);
        Supplier::query()->firstOrCreate(['name' => 'CV Pemasok Contoh'], ['city' => 'Sleman', 'contact_name' => 'Ibu Contoh']);

        $items = [
            ['P000101', 'Kertas A4 80 g', 'rim', 58_000, null],
            ['P000102', 'Pulpen Hitam', 'pcs', 4_000, null],
            ['P000103', 'Toner Printer Laser A4', 'pcs', 450_000, '0012345678905'],
        ];
        foreach (range(4, 28) as $i) {
            $items[] = [sprintf('P%06d', 100 + $i), sprintf('Alat Tulis Contoh %02d', $i), 'pcs', 1_000 * $i, null];
        }
        foreach ($items as [$code, $name, $unit, $price, $barcode]) {
            $product = Product::query()->firstOrCreate(['code' => $code], ['name' => $name, 'unit' => $unit, 'default_price' => $price, 'kind' => 'goods', 'track_stock' => true]);
            if ($barcode !== null && ! $product->barcodes()->exists()) {
                $product->barcodes()->create(['barcode' => $barcode]);
            }
        }
        Product::query()->firstOrCreate(['code' => 'J000001'], ['name' => 'Jasa Pemasangan Contoh', 'unit' => 'paket', 'default_price' => 250_000, 'kind' => 'service']);
        // Generated codes continue after the seeded ones.
        DB::statement("select setval('product_code_seq', greatest((select last_value from product_code_seq), 200))");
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
