<?php

namespace Database\Seeders;

use App\Domain\Numbering\NumberingGuard;
use App\Enums\Role;
use App\Models\Client;
use App\Models\Company;
use App\Models\CompanyBankAccount;
use App\Models\CompanySignatory;
use App\Models\CompanyTaxSetting;
use App\Models\Product;
use App\Models\StockRecord;
use App\Models\Supplier;
use App\Models\User;
use App\Support\BusinessDate;
use App\Support\DataProtection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A comprehensive, synthetic showcase for the preview environment, run after {@see DemoSeeder}
 * (`php artisan db:seed --class=ShowcaseSeeder`). It is not part of the CI end-to-end data: the e2e suite depends on DemoSeeder's exact records.
 *
 * Everything goes through the application's own routes (see {@see ShowcaseClient}) with the clock moved to each event's date, so
 * money is integer rupiah, the stock ledger balances, document numbers are sequential, statuses follow the real rules and the
 * invoices, payments and receivables reconcile. The only rows written directly are the ones DemoSeeder writes directly too:
 * companies with their identity, bank account, signatory and tax settings, and the user accounts.
 *
 * Idempotent: company C003 is the marker. A second run finds it and does nothing; a marker without the closing record means an
 * earlier run stopped half way, and the seeder refuses to guess (start again from `migrate:fresh` and DemoSeeder).
 * Runs only on a disposable database ({@see DataProtection::assertSyntheticAllowed()}). The images are drawn here
 * ({@see ShowcaseImages}; database/seeders/showcase/SOURCES.md).
 */
class ShowcaseSeeder extends Seeder
{
    /** The record that is written last; it tells a finished run from a stopped one. */
    private const CLOSING_CLIENT = 'CV Karya Lama Sejati';

    /** Goods that the standalone receipts, issues and counts below name, so every company has them from the opening stock. */
    private const ALWAYS_STOCKED = [
        'hvs_a4', 'hvs_f4', 'pulpen_gel', 'spidol_wb', 'map_snel', 'lakban', 'stapler', 'toner_hitam', 'tinta_hitam', 'laptop_i5', 'monitor22', 'ups650',
        'switch8', 'router_ac1200', 'utp_cat6', 'kursi_kantor', 'mouse_usb', 'flash32', 'pembersih_lantai', 'sabun_tangan', 'ap_ceiling', 'patchcord',
    ];

    public function run(): void
    {
        DataProtection::assertSyntheticAllowed();

        if (Company::query()->where('code', 'C003')->exists()) {
            if (Client::query()->where('name', self::CLOSING_CLIENT)->where('is_active', false)->exists()) {
                $this->command?->info('Data showcase sudah ada; tidak ada yang diubah.');

                return;
            }
            throw new RuntimeException('ShowcaseSeeder pernah berhenti di tengah jalan. Jalankan migrate:fresh, DemoSeeder, lalu ShowcaseSeeder lagi.');
        }
        foreach (['C001', 'C002'] as $code) {
            if (! Company::query()->where('code', $code)->exists()) {
                throw new RuntimeException('Jalankan DemoSeeder lebih dulu: ShowcaseSeeder memakai perusahaan dan akun demo.');
            }
        }

        $started = microtime(true);
        set_time_limit(0);
        $password = (string) (env('DEMO_PASSWORD') ?: Str::password(16, symbols: false));
        $owner = User::query()->where('email', 'owner1@example.test')->firstOrFail();

        // The file volume's numbering guard survives migrate:fresh; with an empty register it would lock finalizing (docs/02 §6.6).
        if (! DB::table('document_issues')->exists()) {
            Storage::disk('local')->delete(NumberingGuard::PATH);
        }

        $client = new ShowcaseClient;
        try {
            $companies = $this->companies();
            $users = $this->users($password, $owner, $companies);
            $client->as($owner);

            $clientData = ShowcaseCatalog::clients();
            $productData = ShowcaseCatalog::products();
            $clients = $this->clients($client, $clientData);
            $suppliers = $this->suppliers($client);
            $products = $this->products($client, $productData);

            $scenario = new ShowcaseScenario($client, $users, $companies, $clients, $suppliers, $products, $clientData, $productData);
            $planned = $scenario->plan(ShowcaseProjects::all());
            $oldest = max(array_column($planned, 'ago'));
            $events = [...$planned, ...$this->companyEvents($client, $users, $companies, $products, $productData, $oldest)];
            usort($events, fn (array $a, array $b) => [$b['ago'], $a['project'], $a['step']] <=> [$a['ago'], $b['project'], $b['step']]);

            $this->command?->info(sprintf('Memutar %d kejadian dari %d hari lalu sampai hari ini...', count($events), $events[0]['ago']));
            foreach ($events as $i => $event) {
                $scenario->travelTo($event['ago']);
                try {
                    ($event['run'])();
                } catch (\Throwable $e) {
                    throw new RuntimeException(sprintf('Showcase berhenti pada kejadian %d (%s, proyek #%d, %d hari lalu): %s', $i, $event['label'], $event['project'], $event['ago'], $e->getMessage()), 0, $e);
                }
            }
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
            $client->restore();
        }

        // Closing: switch off what is no longer in use. The inactive client is also the record that marks a finished run.
        $client->as($owner);
        foreach ($productData as $key => $data) {
            if ($data['inactive'] ?? false) {
                $client->post('/products/'.$products[$key]->id.'/deactivate');
            }
        }
        $client->post('/suppliers/'.$suppliers['lama']->id.'/deactivate');
        $client->post('/clients/'.$clients['lama']->id.'/deactivate');

        $this->command?->info(sprintf(
            'Showcase selesai dalam %.1f detik: %d perusahaan, %d klien, %d pemasok, %d barang, %d proyek, %d dokumen final.',
            microtime(true) - $started, Company::query()->count(), Client::query()->count(), Supplier::query()->count(), Product::query()->count(),
            DB::table('projects')->count(), DB::table('documents')->where('status', '<>', 'draft')->count(),
        ));
        $this->command?->info('Akun tambahan (sintetis): admin.gudang@, admin.keuangan@, admin.baru@ (harus ganti kata sandi), admin.lama@ (nonaktif), semuanya example.test.');
        if (! env('DEMO_PASSWORD')) {
            $this->command?->warn("Kata sandi akun tambahan: {$password}");
        }
    }

    // ---- companies and people -----------------------------------------------------------------------------------------------------

    /** @return array<string, Company> */
    private function companies(): array
    {
        $companies = [];
        foreach (['C001', 'C002'] as $code) {
            $companies[$code] = Company::query()->where('code', $code)->firstOrFail();
        }
        foreach (ShowcaseCatalog::companies() as $code => $data) {
            $company = Company::query()->create([
                'code' => $code, 'legal_name' => $data['legal_name'], 'legal_form' => $data['legal_form'], 'address' => $data['address'], 'city' => $data['city'],
                'phone' => $data['phone'], 'email' => $data['email'], 'npwp' => $data['npwp'], 'nib' => $data['nib'], 'due_days' => $data['due_days'],
                'quotation_validity_days' => $data['quotation_validity_days'], 'payment_terms_text' => $data['payment_terms_text'],
            ]);
            foreach ([['signatory', true], ['second_signatory', false]] as [$key, $default]) {
                if (isset($data[$key])) {
                    $signatory = new CompanySignatory(['name' => $data[$key][0], 'position' => $data[$key][1], 'is_default' => $default]);
                    $signatory->company_id = $company->id;
                    $signatory->save();
                }
            }
            foreach ([['bank', true], ['second_bank', false]] as [$key, $default]) {
                if (isset($data[$key])) {
                    $bank = new CompanyBankAccount(['bank_name' => $data[$key][0], 'account_number' => $data[$key][1], 'account_holder' => $data['legal_name'],
                        'branch' => $data[$key][2], 'is_default' => $default]);
                    $bank->company_id = $company->id;
                    $bank->save();
                }
            }
            CompanyTaxSetting::query()->create([
                'company_id' => $company->id, 'effective_from' => Company::FIRST_TAX_DATE, 'is_pkp' => false, 'ppn_rate' => '0.00',
                'dpp_numerator' => 1, 'dpp_denominator' => 1, 'rounding' => 'half_up',
            ]);
            if ($data['pkp_from'] !== null) {
                CompanyTaxSetting::query()->create([
                    'company_id' => $company->id, 'effective_from' => $data['pkp_from'], 'is_pkp' => true, 'ppn_rate' => '12.00',
                    'dpp_numerator' => 11, 'dpp_denominator' => 12, 'rounding' => 'half_up',
                ]);
            }
            $companies[$code] = $company;
        }

        return $companies;
    }

    /**
     * The demo owner and admin1, plus the extra admins of Pengaturan › Pengguna. admin1 gets C003 as well, so the grants differ.
     *
     * @param  array<string, Company>  $companies
     * @return array<string, User>
     */
    private function users(string $password, User $owner, array $companies): array
    {
        $admin1 = User::query()->where('email', 'admin1@example.test')->firstOrFail();
        $admin1->companies()->syncWithoutDetaching([$companies['C003']->id]);
        $users = ['owner' => $owner, 'admin1' => $admin1];

        $keys = ['admin.gudang@example.test' => 'gudang', 'admin.keuangan@example.test' => 'keuangan', 'admin.baru@example.test' => 'baru', 'admin.lama@example.test' => 'lama'];
        foreach (ShowcaseCatalog::users() as $row) {
            $toggles = ['can_purchases' => false, 'can_profit' => false, 'can_import' => false, 'can_reports' => false, 'can_stock_adjust' => false, ...$row['toggles']];
            $user = new User([
                'name' => $row['name'], 'email' => $row['email'], 'password' => Hash::make($password), 'role' => Role::Admin,
                'is_active' => $row['active'], 'must_change_password' => $row['must_change'], ...$toggles,
            ]);
            $user->forceFill(['last_sign_in_at' => $row['last_sign_in_days'] === null ? null : now()->subDays($row['last_sign_in_days'])])->save();
            $user->companies()->sync(array_map(fn (string $code) => $companies[$code]->id, $row['companies']));
            $users[$keys[$row['email']]] = $user;
        }

        return $users;
    }

    // ---- master data ---------------------------------------------------------------------------------------------------------------

    /**
     * @param  array<string, array<string, mixed>>  $data
     * @return array<string, Client>
     */
    private function clients(ShowcaseClient $app, array $data): array
    {
        $out = [];
        foreach ($data as $key => $row) {
            $app->post('/clients', array_filter([
                'name' => $row['name'], 'kind' => $row['kind'], 'address' => $row['address'], 'city' => $row['city'], 'phone' => $row['phone'],
                'email' => $row['email'], 'npwp' => $row['npwp'],
            ], fn ($v) => $v !== null));
            $client = Client::query()->where('name', $row['name'])->firstOrFail();
            foreach ($row['units'] as [$name, $address]) {
                $app->post("/clients/{$client->id}/units", ['name' => $name, 'address' => $address, 'city' => $row['city']]);
            }
            foreach ($row['contacts'] as $contact) {
                [$name, $position, $nip, $roles, $unit] = $contact;
                $app->post("/clients/{$client->id}/contacts", array_filter([
                    'name' => $name, 'position' => $position, 'nip' => $nip, 'roles' => $roles,
                    'client_unit_id' => $unit === null ? null : $client->units()->where('name', $unit)->value('id'),
                    'phone' => '0812 555 '.sprintf('%04d', crc32($name) % 10000),
                ], fn ($v) => $v !== null) + ['roles' => $roles]);
            }
            $out[$key] = $client;
        }

        return $out;
    }

    /** @return array<string, Supplier> */
    private function suppliers(ShowcaseClient $app): array
    {
        $out = [];
        foreach (ShowcaseCatalog::suppliers() as $key => $row) {
            $app->post('/suppliers', array_filter($row, fn ($v) => $v !== null));
            $out[$key] = Supplier::query()->where('name', $row['name'])->firstOrFail();
        }

        return $out;
    }

    /**
     * Products through A-MD-07, with their photo where they have one: the picture is drawn here and then sent like an upload,
     * so the application's own pipeline validates it, re-encodes it and writes the full size and the thumbnail.
     *
     * @param  array<string, array<string, mixed>>  $data
     * @return array<string, Product>
     */
    private function products(ShowcaseClient $app, array $data): array
    {
        $folder = sys_get_temp_dir().'/latansajogja-showcase-'.getmypid();
        @mkdir($folder, 0700, true);
        $out = [];
        $barcode = 0;
        foreach ($data as $key => $row) {
            $payload = [
                'name' => $row['name'], 'kind' => $row['kind'], 'code' => null, 'unit' => $row['unit'], 'default_price' => $row['price'],
                'specification' => $row['spec'], 'track_stock' => $row['kind'] === 'goods', 'barcodes' => $row['barcode'] ? [ShowcaseCatalog::ean13(++$barcode)] : [],
            ];
            $files = [];
            if ($row['photo'] !== null) {
                $path = ShowcaseImages::render($row['photo'][0], $row['photo'][1], "{$folder}/{$key}.jpg");
                $files['photo'] = new UploadedFile($path, "{$key}.jpg", 'image/jpeg', null, true);
                $payload['track_stock'] = $payload['track_stock'] ? '1' : '0';
            }
            $app->post('/products', $payload, $files);
            $out[$key] = Product::query()->where('name', $row['name'])->firstOrFail();
        }
        foreach (glob("{$folder}/*") ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($folder);

        return $out;
    }

    // ---- stock events of the companies ---------------------------------------------------------------------------------------------

    /**
     * Opening stock, a standalone receipt (one cancelled), manual issues and counts. Each is an event on the same timeline as the projects.
     *
     * @param  array<string, User>  $users
     * @param  array<string, Company>  $companies
     * @param  array<string, Product>  $products
     * @param  array<string, array<string, mixed>>  $productData
     * @return list<array{ago: int, project: int, step: int, label: string, run: \Closure}>
     */
    private function companyEvents(ShowcaseClient $app, array $users, array $companies, array $products, array $productData, int $oldest): array
    {
        $events = [];
        $add = function (int $ago, string $label, \Closure $run) use (&$events) {
            $events[] = ['ago' => $ago, 'project' => -1, 'step' => count($events), 'label' => $label, 'run' => $run];
        };
        $uuid = fn () => (string) Str::uuid();
        $today = fn () => BusinessDate::today();
        $opening = $oldest + 12;

        // Opening stock, entered by the owner (who sees the costs): every tracked product, in quantities that fit the kind of goods and
        // the size of the company. A few lines are small on purpose, so the stock list has items that are nearly out.
        $weights = ['C001' => 0.3, 'C002' => 1.0, 'C003' => 0.7, 'C004' => 0.5];
        foreach ($weights as $code => $weight) {
            $add($opening, "opening {$code}", function () use ($app, $users, $companies, $products, $productData, $code, $weight, $uuid) {
                $lines = [];
                foreach ($productData as $key => $row) {
                    if ($row['kind'] !== 'goods' || ($row['inactive'] ?? false)) {
                        continue;
                    }
                    if ($code !== 'C002' && ! in_array($key, self::ALWAYS_STOCKED, true) && crc32($key.$code) % 7 === 0) {
                        continue; // not every company stocks everything
                    }
                    $qty = max(3, (int) round(self::baseQuantity($row['price']) * $weight));
                    if (crc32($code.$key) % 11 === 0) {
                        $qty = 2 + crc32($key) % 3; // nearly out
                    }
                    $lines[] = ['product_id' => $products[$key]->id, 'quantity' => (string) $qty, 'unit_cost' => ShowcaseScenario::cost($key, $row['price'])];
                }
                $app->as($users['owner'])->post('/stock/receipts', [
                    'company_id' => $companies[$code]->id, 'source' => 'opening', 'record_date' => BusinessDate::today(), 'client_uuid' => $uuid(), 'lines' => $lines,
                ]);
            });
        }

        // A standalone receipt without a purchase order, and a receipt that was entered wrongly and cancelled.
        $receipt = function (string $company, string $actor, array $lines, ?string $supplier, bool $cancel) use ($app, $users, $companies, $products, $productData, $uuid, $today) {
            return function () use ($app, $users, $companies, $products, $productData, $uuid, $today, $company, $actor, $lines, $supplier, $cancel) {
                $payload = [
                    'company_id' => $companies[$company]->id, 'source' => 'no_po', 'record_date' => $today(), 'client_uuid' => $key = $uuid(),
                    'supplier_id' => $supplier === null ? null : Supplier::query()->where('name', ShowcaseCatalog::suppliers()[$supplier]['name'])->value('id'),
                    'supplier_reference' => 'NOTA-'.strtoupper(substr($key, 0, 6)),
                    'lines' => array_map(fn ($l) => ['product_id' => $products[$l[0]]->id, 'quantity' => (string) $l[1], 'unit_cost' => ShowcaseScenario::cost($l[0], $productData[$l[0]]['price'])], $lines),
                ];
                $app->as($users[$actor])->post('/stock/receipts', $payload);
                if ($cancel) {
                    $record = StockRecord::query()->where('client_uuid', $key)->firstOrFail();
                    $app->as($users[$actor])->post("/stock/records/{$record->id}/cancel", ['reason' => 'Jumlah salah input, barang belum benar-benar datang.']);
                }
            };
        };
        $add(205, 'receipt C002', $receipt('C002', 'gudang', [['hvs_a4', 40], ['pulpen_gel', 24], ['spidol_wb', 60], ['map_snel', 100]], 'indo_grosir', false));
        $add(140, 'receipt C003', $receipt('C003', 'gudang', [['toner_hitam', 6], ['tinta_hitam', 10]], 'teknoindo', false));
        $add(98, 'receipt C003 cancelled', $receipt('C003', 'keuangan', [['laptop_i5', 40]], 'teknoindo', true));
        $add(55, 'receipt C004', $receipt('C004', 'keuangan', [['ap_ceiling', 12], ['switch8', 10], ['patchcord', 50]], 'jaringan', false));

        // Manual issues (Keluarkan barang) for reasons other than a project.
        $issue = function (string $company, string $actor, string $reason, array $lines, ?string $note) use ($app, $users, $companies, $products, $uuid, $today) {
            return fn () => $app->as($users[$actor])->post('/stock/issues', array_filter([
                'company_id' => $companies[$company]->id, 'reason' => $reason, 'note' => $note, 'record_date' => $today(), 'client_uuid' => $uuid(),
                'lines' => array_map(fn ($l) => ['product_id' => $products[$l[0]]->id, 'quantity' => (string) $l[1]], $lines),
            ], fn ($v) => $v !== null));
        };
        $add(330, 'issue own use', $issue('C002', 'gudang', 'own_use', [['hvs_a4', 4], ['pulpen_gel', 2], ['spidol_wb', 6]], null));
        $add(240, 'issue damaged', $issue('C003', 'gudang', 'damaged', [['switch8', 1], ['mouse_usb', 2]], null));
        $add(175, 'issue sample', $issue('C002', 'admin1', 'sample', [['router_ac1200', 1]], null));
        $add(120, 'issue lost', $issue('C004', 'keuangan', 'lost', [['flash32', 3]], null));
        $add(30, 'issue other', $issue('C002', 'gudang', 'other', [['pembersih_lantai', 3], ['sabun_tangan', 2]], 'Dipakai membersihkan gudang setelah banjir kecil.'));

        // Counts (Hitung stok): one posted with differences, one posted without, one left open (waiting to be posted).
        $count = function (string $company, array $keys, array $deltas, bool $post, int $linesToCount) use ($app, $users, $companies, $products, $uuid) {
            return function () use ($app, $users, $companies, $products, $uuid, $company, $keys, $deltas, $post, $linesToCount) {
                $worker = $users[$company === 'C004' ? 'keuangan' : 'gudang'];
                $key = $uuid();
                $app->as($worker)->post('/stock/counts', ['company_id' => $companies[$company]->id, 'scope' => 'selected', 'product_ids' => array_map(fn ($k) => $products[$k]->id, $keys), 'client_uuid' => $key]);
                $record = StockRecord::query()->where('client_uuid', $key)->firstOrFail();
                foreach (array_slice($keys, 0, $linesToCount) as $i => $k) {
                    $system = (string) (DB::table('stock_balances')->where('company_id', $companies[$company]->id)->where('product_id', $products[$k]->id)->value('quantity') ?? '0');
                    $counted = max(0, (int) round((float) $system) + ($deltas[$i] ?? 0));
                    $app->as($worker)->put("/stock/counts/{$record->id}/lines/{$products[$k]->id}", ['counted_quantity' => (string) $counted]);
                }
                if ($post) {
                    $record->refresh();
                    $app->as($users['owner'])->post("/stock/counts/{$record->id}/post", ['version' => $record->version]);
                }
            };
        };
        $add(150, 'count C002', $count('C002', ['hvs_a4', 'pulpen_gel', 'toner_hitam', 'laptop_i5', 'monitor22', 'ups650'], [-3, 0, -1, 0, 1, -2], true, 6));
        $add(75, 'count C003', $count('C003', ['switch8', 'router_ac1200', 'utp_cat6', 'kursi_kantor'], [0, 0, 0, 0], true, 4));
        $add(4, 'count C002 open', $count('C002', ['hvs_f4', 'spidol_wb', 'map_snel', 'lakban', 'stapler'], [-2, 0, 3], false, 3));

        return $events;
    }

    /** How many of a good the biggest company opens with: cheap items by the hundred, expensive ones by the handful. */
    private static function baseQuantity(int $price): int
    {
        return match (true) {
            $price < 20_000 => 120,
            $price < 100_000 => 60,
            $price < 600_000 => 24,
            $price < 2_000_000 => 14,
            default => 8,
        };
    }
}
