<?php

use App\Models\Company;
use App\Models\User;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MatrixRecords;

/*
| T-SEC-02 (complete): every route with a record parameter returns 404 when it is given a record of another company
| (IDOR), before any capability check (404 before 403), and 404 for an ID that is not a record number. The matrix is
| built from the registered routes, so a route added later is covered without touching this file; a parameter name that
| is not classified below fails the build.
*/

/** Parameters whose record belongs to one company: out of the user's scope it does not exist (SC-04). */
const SCOPED_PARAMETERS = ['company', 'project', 'document', 'attachment', 'purchase', 'record', 'delivery', 'return', 'invoice', 'payment', 'account', 'signatory',
    // S17: a supplier payment and an other project cost.
    'supplierPayment', 'cost',
    // S-77: an opening receivable (piutang awal) and one of its collections.
    'openingReceivable', 'openingCollection'];

/** Parameters of shared records (master data, accounts) and the route's own tokens: no company owns them. */
const SHARED_PARAMETERS = ['client', 'unit', 'contact', 'supplier', 'product', 'user', 'size',
    // S20: the backup packages, uploads and recoveries of S-76 belong to the installation, not to a company (owner only).
    'backup', 'upload', 'recovery', 'index',
    // S18: the template kind of S-54 is a fixed word, and an import preview belongs to the user who uploaded the file (a token
    // of anybody else is a 404 in ImportTest), not to a company.
    'kind', 'token',
    // S-60: the report is one of four fixed Indonesian names; every figure in it is filtered to the user's companies.
    'report'];

/** @return list<array{route: LaravelRoute, method: string, uri: string, parameters: list<string>}> */
function routesWithParameters(): array
{
    $out = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        preg_match_all('/\{(\w+)\??\}/', $route->uri(), $found);
        if ($found[1] === []) {
            continue;
        }
        foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
            $out[] = ['route' => $route, 'method' => $method, 'uri' => $route->uri(), 'parameters' => $found[1]];
        }
    }

    return $out;
}

/** @param  array<string, int|string>  $records */
function scopeUrl(string $uri, array $records, Company $company, User $target): string
{
    $count = str_starts_with($uri, 'stock/counts/');
    $map = ['{company}' => $company->id, '{user}' => $target->id, '{account}' => 1, '{signatory}' => 1, '{size}' => 'thumb', ...$records];
    if ($count) {
        $map['{record}'] = $records['{count}'];
    }

    return '/'.str_replace(array_keys($map), array_map('strval', array_values($map)), $uri);
}

test('every route parameter is classified as company-owned or shared', function () {
    $names = collect(routesWithParameters())->pluck('parameters')->flatten()->unique()->values()->all();

    expect(array_values(array_diff($names, [...SCOPED_PARAMETERS, ...SHARED_PARAMETERS])))->toBe([], 'Classify the new route parameter in ScopeMatrixTest')
        ->and(array_values(array_intersect(SCOPED_PARAMETERS, SHARED_PARAMETERS)))->toBe([]);
})->group('T-SEC-02');

test('a record of another company is a 404 on every route, before any capability is checked and without leaking it', function () {
    Storage::fake('local');
    $mine = Company::factory()->create(['code' => 'C001', 'legal_name' => 'CV Rahasia Pemilik']);
    $theirs = Company::factory()->create(['code' => 'C002', 'legal_name' => 'PT Perusahaan Lain']);
    $records = MatrixRecords::for($mine);
    $target = User::factory()->admin([$mine])->create();
    $owner = User::factory()->owner()->create();
    // Two outsiders of company C002: one with every toggle on (a capability never explains the answer) and one with
    // none (the 404 comes before the 403 a missing capability would give).
    $everything = User::factory()->admin([$theirs])->create(['can_purchases' => true, 'can_profit' => true, 'can_import' => true, 'can_reports' => true, 'can_stock_adjust' => true]);
    $nothing = User::factory()->admin([$theirs])->create(['can_purchases' => false, 'can_profit' => false, 'can_import' => false, 'can_reports' => false, 'can_stock_adjust' => false]);
    $covered = [];
    $positive = 0;

    foreach (routesWithParameters() as ['route' => $route, 'method' => $method, 'uri' => $uri, 'parameters' => $parameters]) {
        if (array_intersect($parameters, SCOPED_PARAMETERS) === []) {
            continue;
        }
        $url = scopeUrl($uri, $records, $mine, $target);
        foreach ([$everything, $nothing] as $outsider) {
            $this->app['auth']->forgetGuards();
            $response = $this->actingAs($outsider)->withSession(['auth.password_confirmed_at' => time()])->call($method, $url);
            expect($response->getStatusCode())->toBe(404, "{$method} {$uri} as an outsider");
            expect($response->getContent())->not->toContain('CV Rahasia Pemilik')->not->toContain($mine->code.'-');
        }
        $covered[] = "{$method} {$uri}";

        // The control: the owner reaches the same page, so the 404 above is the scope and not a wrong URL.
        if ($method === 'GET' && ! in_array($uri, ['products/{product}/photo/{size}'], true)) {
            $this->app['auth']->forgetGuards();
            $response = $this->actingAs($owner)->get($url);
            expect($response->getStatusCode())->not->toBe(404, "GET {$uri} as the owner");
            $positive++;
        }
    }

    expect(count($covered))->toBeGreaterThanOrEqual(80)->and($positive)->toBeGreaterThan(20);
})->group('T-SEC-02', 'T-SEC-01');

test('an ID that is not a record number is a 404 on every route, never a database error', function () {
    $owner = User::factory()->owner()->create();
    $checked = 0;

    foreach (routesWithParameters() as ['method' => $method, 'uri' => $uri, 'parameters' => $parameters]) {
        foreach (array_diff($parameters, ['size']) as $parameter) {
            foreach (['abc', '99999999999999999999', '1;drop'] as $bad) {
                $url = '/'.preg_replace('/\{(\w+)\??\}/', '1', str_replace('{'.$parameter.'}', $bad, $uri));
                $url = str_replace(' ', '', $url);
                $this->app['auth']->forgetGuards();
                $status = $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])->call($method, $url)->getStatusCode();
                expect($status)->toBe(404, "{$method} {$url}");
                $checked++;
            }
        }
    }

    expect($checked)->toBeGreaterThan(300);
})->group('T-SEC-02');
