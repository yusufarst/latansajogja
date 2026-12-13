<?php

use App\Backup\Uploads;
use App\Enums\Capability;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\Document;
use App\Models\Project;
use App\Models\StockRecord;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BackupFixtures;
use Tests\Support\MatrixRecords;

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

/** @param  array<string, int|string>  $records */
function fillRoute(string $uri, User $target, Company $company, array $records = []): string
{
    return str_replace(['{user}', '{company}', ...array_keys($records)], [(string) $target->id, (string) $company->id, ...array_map('strval', $records)], $uri);
}

test('every implemented action route answers guest, admin without capability and owner as its permission says', function () {
    Storage::fake('local');
    $company = Company::factory()->create();
    $target = User::factory()->admin([$company])->create();
    $admin = User::factory()->admin([$company])->create(['can_purchases' => false]);
    $owner = User::factory()->owner()->create();
    // S20: a verified package, an upload of the owner and a failed recovery for the S-76 routes (owner only).
    $records = [...MatrixRecords::for($company), ...BackupFixtures::matrix($owner), ...MatrixRecords::importPreview($owner)];
    $checked = 0;
    // A-CO-10 is otherwise refused for everyone while Q-08 stays at its default.
    config(['app.signature_images_allowed' => true]);

    foreach (implementedActionRoutes() as [$id, $method, $uri, $permission]) {
        if (in_array($permission, ['guest', 'public'], true)) {
            continue;
        }
        // An earlier owner call (A-CO-09) may have deactivated the company, which refuses the admin's new projects there (BR-05).
        Company::query()->whereKey($company->id)->update(['is_active' => true]);
        $admin->forgetScope();
        // The S-47 routes take a count being made where the S-48 routes take a posted record.
        $url = fillRoute($uri, $target, $company, str_starts_with($uri, '/stock/counts/') ? [...$records, '{record}' => $records['{count}']] : $records);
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
            if ($method === 'DELETE' && str_contains($uri, '{attachment}') && ! Attachment::query()->whereKey($records['{attachment}'])->exists()) {
                MatrixRecords::attachment($company, Project::query()->findOrFail($records['{project}']), $records['{attachment}']);
            }
            if ($method === 'DELETE' && str_starts_with($uri, '/stock/counts/') && ! StockRecord::query()->whereKey($records['{count}'])->exists()) {
                MatrixRecords::count($company, $records['{count}']);
            }
            $response = $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])->call($method, $url);
            expect(in_array($response->getStatusCode(), [403, 404], true))->toBeFalse("{$id} owner got {$response->getStatusCode()}");
            // The owner's own discard of the upload (A-BAK-12) is undone for the routes that follow.
            if ($method === 'DELETE' && str_contains($uri, '{upload}') && Uploads::find($records['{upload}']) === null) {
                BackupFixtures::upload($owner, $records['{upload}']);
            }
            // The owner's own deletion of the count is undone for the routes that follow.
            if ($method === 'DELETE' && str_starts_with($uri, '/stock/counts/') && ! StockRecord::query()->whereKey($records['{count}'])->exists()) {
                MatrixRecords::count($company, $records['{count}']);
            }
        }
        $checked++;
    }

    expect($checked)->toBeGreaterThanOrEqual(10);
})->group('T-SEC-01');

test('the routes of S13 are part of the matrix and the Owner decisions stay with the Owner', function () {
    $routes = collect(implementedActionRoutes())->keyBy(0);
    foreach (['A-DASH-01', 'A-DASH-02', 'A-DOC-13', 'A-PRJ-09', 'A-PRJ-10', 'A-PRJ-11', 'A-PRJ-12', 'A-PRJ-16', 'A-SRCH-01'] as $id) {
        expect($routes->has($id))->toBeTrue("{$id} is registered and in the matrix");
    }
    expect($routes['A-PRJ-10'][3])->toBe('projects.override')->and($routes['A-PRJ-11'][3])->toBe('projects.override')
        ->and($routes['A-PRJ-09'][3])->toBe('projects.manage')->and($routes['A-PRJ-12'][3])->toBe('projects.manage')
        ->and($routes['A-SRCH-01'][3])->toBe('authenticated')->and($routes['A-DASH-02'][3])->toBe('authenticated');

    // projects.override is owner-only: no toggle reaches an admin, so the matrix 403 for the admin is the rule, not a default.
    $override = collect(contract('permissions')['capabilities'])->firstWhere('id', 'projects.override');
    expect($override['owner_only'])->toBeTrue();
    $everything = User::factory()->admin()->create(['can_purchases' => true, 'can_profit' => true, 'can_import' => true, 'can_reports' => true, 'can_stock_adjust' => true]);
    expect($everything->hasCapability(Capability::ProjectsOverride))->toBeFalse();
})->group('T-SEC-01');
