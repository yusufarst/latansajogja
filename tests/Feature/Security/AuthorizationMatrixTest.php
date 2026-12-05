<?php

use App\Enums\Capability;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\ClientUnit;
use App\Models\Company;
use App\Models\Document;
use App\Models\Product;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/*
| T-SEC-01 (authorization part): the capability enum equals permissions.json, and every implemented action route
| called as guest, as an admin without the capability and as the owner gets the expected redirect, 403 or pass.
| Later slices add their routes automatically: the matrix is built from contracts/actions.json.
*/

test('the PHP capability enum equals permissions.json', function () {
    $perms = contract('permissions');

    expect(array_map(fn ($c) => $c->value, Capability::cases()))->toBe(array_column($perms['capabilities'], 'id'));

    $admin = collect($perms['roles'])->firstWhere('id', 'admin');
    expect(array_map(fn ($c) => $c->value, Capability::ADMIN_BASE))->toBe($admin['capabilities']);

    $toggles = collect($perms['toggles'])->mapWithKeys(fn ($t) => ['can_'.substr($t['id'], strlen('toggle.')) => $t['grants']])->all();
    expect(array_map(fn ($c) => $c->value, Capability::TOGGLES))->toBe($toggles);

    foreach ($perms['capabilities'] as $cap) {
        $inAdminReach = in_array($cap['id'], $admin['capabilities'], true) || in_array($cap['id'], $toggles, true);
        expect($inAdminReach)->toBe(! $cap['owner_only'], "{$cap['id']} owner_only mismatch");
    }
})->group('T-SEC-01');

/** @return list<array{0: string, 1: string, 2: string, 3: string}> [actionId, method, uri, permission] */
function implementedActionRoutes(): array
{
    $registered = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        foreach ($route->methods() as $m) {
            $registered[$m.' '.preg_replace('/\{[^}]+\}/', '{}', '/'.ltrim($route->uri(), '/'))] = $route;
        }
    }
    $out = [];
    foreach (contract('actions')['actions'] as $action) {
        if (($action['method'] ?? '—') === '—' || ! str_starts_with((string) ($action['route'] ?? ''), '/')) {
            continue;
        }
        $key = $action['method'].' '.preg_replace('/\{[^}]+\}/', '{}', $action['route']);
        if (isset($registered[$key]) && ! str_contains($action['route'], '[')) {
            $out[] = [$action['id'], $action['method'], $action['route'], $action['permission']];
        }
    }

    return $out;
}

/** @return array<string, int> one record per route parameter of the master data routes */
function masterDataRecords(?Company $company = null): array
{
    return (function () use ($company) {
        $client = Client::factory()->create();
        $unit = new ClientUnit(['name' => 'Unit Contoh']);
        $unit->client_id = $client->id;
        $unit->save();
        $contact = new ClientContact(['name' => 'Kontak Contoh', 'roles' => []]);
        $contact->client_id = $client->id;
        $contact->save();

        $records = ['{client}' => $client->id, '{unit}' => $unit->id, '{contact}' => $contact->id,
            '{supplier}' => Supplier::factory()->create()->id, '{product}' => Product::factory()->create()->id];
        if ($company) {
            $project = Project::factory()->for($company)->withItems([['Barang Contoh', '1', 1000]])->create();
            $records['{project}'] = $project->id;
            $records['{document}'] = Document::query()->create([
                'company_id' => $company->id, 'project_id' => $project->id, 'type' => 'PNW', 'source_type' => 'project',
                'source_id' => $project->id, 'lineage_id' => (string) Str::uuid(), 'number_code' => 'PNW',
                'document_date' => '2026-06-01', 'client_uuid' => (string) Str::uuid(),
            ])->id;
        }

        return $records;
    })();
}

/** @param  array<string, int>  $records */
function fillRoute(string $uri, User $target, Company $company, array $records = []): string
{
    return str_replace(['{user}', '{company}', ...array_keys($records)], [(string) $target->id, (string) $company->id, ...array_map('strval', $records)], $uri);
}

test('every implemented action route answers guest, admin without capability and owner as its permission says', function () {
    $company = Company::factory()->create();
    $target = User::factory()->admin([$company])->create();
    $admin = User::factory()->admin([$company])->create(['can_purchases' => false]);
    $owner = User::factory()->owner()->create();
    $records = masterDataRecords($company);
    $checked = 0;
    // A-CO-10 is otherwise refused for everyone while Q-08 stays at its default.
    config(['app.signature_images_allowed' => true]);

    foreach (implementedActionRoutes() as [$id, $method, $uri, $permission]) {
        if (in_array($permission, ['guest', 'public'], true)) {
            continue;
        }
        // An earlier owner call (A-CO-09) may have deactivated the company, which takes it out of the admin's scope.
        Company::query()->whereKey($company->id)->update(['is_active' => true]);
        $admin->forgetScope();
        $url = fillRoute($uri, $target, $company, $records);
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        // Guest: sent to sign in (or 401 for JSON-only Fortify endpoints).
        $guest = $this->call($method, $url);
        expect(in_array($guest->getStatusCode(), [302, 401], true))->toBeTrue("{$id} guest got {$guest->getStatusCode()}");
        if ($guest->getStatusCode() === 302) {
            expect($guest->headers->get('Location'))->toBe(url('/login'), "{$id} guest");
        }

        if ($permission !== 'authenticated') {
            $capability = Capability::from($permission);
            $allowed = $admin->hasCapability($capability);
            $response = $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->call($method, $url);
            if (! $allowed) {
                expect($response->getStatusCode())->toBe(403, "{$id} admin without {$permission}");
            } else {
                expect($response->getStatusCode())->not->toBe(403, "{$id} admin with {$permission}");
            }

            // A record the admin's call deleted (a draft, A-DOC-12) is put back so the owner's call reaches it too.
            if ($method === 'DELETE' && str_contains($uri, '{document}') && ! Document::query()->whereKey($records['{document}'])->exists()) {
                (new Document)->forceFill([
                    'id' => $records['{document}'], 'company_id' => $company->id, 'project_id' => $records['{project}'], 'type' => 'PNW',
                    'source_type' => 'project', 'source_id' => $records['{project}'], 'lineage_id' => (string) Str::uuid(),
                    'number_code' => 'PNW', 'document_date' => '2026-06-01', 'client_uuid' => (string) Str::uuid(),
                ])->save();
            }
            $response = $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])->call($method, $url);
            expect(in_array($response->getStatusCode(), [403, 404], true))->toBeFalse("{$id} owner got {$response->getStatusCode()}");
        }
        $checked++;
    }

    expect($checked)->toBeGreaterThanOrEqual(10);
})->group('T-SEC-01');
