<?php

use App\Backup\Volume;
use App\Enums\Role;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ShowcaseSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\DeliveryScenario;
use Tests\Support\PropsContracts;

/*
| T-CAP-03: the page props contracts (contracts/props/**.json, COMMON-GAP-002) are current with what the pages send. The
| test seeds the synthetic showcase on the disposable test database, opens every implemented page of the capability
| matrix as the owner and the admin (guest pages as a guest), and compares the props' shapes with the committed files.
| Regenerate with: PROPS_CONTRACT_WRITE=1 php artisan test --filter=T-CAP-03
| Without PHP at hand, the failure message carries every file (JSON map, gzip, base64) between PROPS-CONTRACT markers.
*/

afterEach(fn () => Volume::fake(null));

test('T-CAP-03 the committed page props contracts match what every page sends, per role', function () {
    Storage::fake('local');
    // The real disk's free share is sometimes a whole number, which JSON sends as an integer; a fixed share keeps the
    // documented float (BackupHealth::disk) a number in every run.
    Volume::fake(123_456_789, 1_000_000_000);
    putenv('DEMO_PASSWORD=kata-sandi-demo-uji');
    $this->seed(DemoSeeder::class);
    $this->seed(ShowcaseSeeder::class);
    putenv('DEMO_PASSWORD');

    $owner = User::query()->where('email', 'owner1@example.test')->sole();
    $admin = User::query()->where('email', 'admin1@example.test')->sole();
    $mustChange = User::query()->forceCreate([
        'name' => 'Pengguna Baru Contoh', 'email' => 'baru@example.test', 'password' => Hash::make('kata-sandi-sementara'),
        'role' => Role::Admin, 'is_active' => true, 'must_change_password' => true,
    ]);
    $mustChange->companies()->sync($admin->companies()->pluck('companies.id'));
    // The showcase finalizes every delivery: one draft, made through the app's own route, opens S-33 *Ubah pengiriman*.
    $scenario = DeliveryScenario::make('ZDRF');
    $this->actingAs($scenario->owner)->post("/projects/{$scenario->project->id}/deliveries", $scenario->payload([
        ['project_item_id' => $scenario->printerItem->id, 'quantity' => '1', 'source' => 'direct'],
    ]))->assertSessionHasNoErrors();

    // No seeder records an opening receivable: one, made through its own route, opens S-77's detail (JOGJA-GAP-010).
    $this->actingAs($owner)->post('/opening-receivables', [
        'client_uuid' => (string) Str::uuid(), 'company_id' => $owner->companyIds()[0],
        'client_id' => Client::query()->where('is_active', true)->orderBy('id')->value('id'),
        'legacy_reference' => 'SALDO-CONTOH-1', 'effective_date' => '2026-01-02', 'amount' => 1_250_000, 'due_date' => '2026-02-01',
    ])->assertSessionHasNoErrors();

    $contracts = PropsContracts::build($this, base_path(), ['owner' => $owner, 'admin' => $admin], $mustChange);
    $generated = array_map(PropsContracts::json(...), $contracts);

    if (getenv('PROPS_CONTRACT_WRITE') === '1') {
        foreach (glob(base_path(PropsContracts::DIR).'/{,*/,*/*/,*/*/*/}*.json', GLOB_BRACE) ?: [] as $old) {
            unlink($old);
        }
        foreach ($generated as $path => $json) {
            @mkdir(dirname(base_path($path)), 0775, true);
            file_put_contents(base_path($path), $json);
        }
    }

    $committed = [];
    foreach (glob(base_path(PropsContracts::DIR).'/{,*/,*/*/,*/*/*/}*.json', GLOB_BRACE) ?: [] as $file) {
        $committed[substr($file, strlen(base_path()) + 1)] = (string) file_get_contents($file);
    }
    ksort($committed);

    $uncaptured = $contracts[PropsContracts::DIR.'/_shared.json']['uncaptured'];
    expect($committed === $generated)->toBeTrue(
        "Stale contracts/props: regenerate with PROPS_CONTRACT_WRITE=1 php artisan test --filter=T-CAP-03\n"
        .'Uncaptured: '.json_encode($uncaptured, JSON_UNESCAPED_SLASHES)."\n"
        .'Differs: '.implode(', ', array_keys(array_diff_assoc($generated, $committed) + array_diff_assoc($committed, $generated)))."\n"
        ."PROPS-CONTRACT-BEGIN\n".chunk_split(base64_encode((string) gzencode(json_encode($generated, JSON_THROW_ON_ERROR), 9)), 100, "\n").'PROPS-CONTRACT-END'
    );
    expect($uncaptured)->toBe([], 'Pages no record could open');
})->group('T-CAP-03');

test('T-CAP-03 shapes merge: a key seen every time is required, several types are listed, an empty map adds nothing', function () {
    $a = PropsContracts::shape(json_decode('{"id": 1, "name": "A", "tags": [], "meta": {"x": 1}, "due": null}', false));
    $b = PropsContracts::shape(json_decode('{"id": 2, "tags": ["x"], "meta": [], "due": "2026-01-01", "rate": 1.5}', false));
    $merged = PropsContracts::merge($a, $b);

    expect($merged['required'])->toBe(['due', 'id', 'meta', 'tags'])
        ->and($merged['properties']['due']['type'])->toBe(['null', 'string'])
        ->and($merged['properties']['tags'])->toBe(['type' => 'array', 'items' => ['type' => 'string']])
        ->and($merged['properties']['meta']['type'])->toBe(['array', 'object'])
        ->and($merged['properties']['meta']['required'])->toBe(['x'])
        ->and($merged['properties']['rate']['type'])->toBe('number')
        ->and(PropsContracts::merge(['type' => 'integer'], ['type' => 'number'])['type'])->toBe('number');
})->group('T-CAP-03');
