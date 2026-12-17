<?php

use Tests\Support\CapabilityMatrix;

/*
| T-CAP-01: the backend capability matrix (contracts/capability-matrix.json and the generated section of
| docs/BACKEND-CAPABILITY-MATRIX.md) is current with the contracts, the registered routes, their handlers and middleware,
| the navigation and the tests, and every contract action is implemented, browser-only or listed for a later slice.
| Regenerate with: CAPABILITY_MATRIX_WRITE=1 php artisan test --filter=T-CAP-01
| Without PHP at hand, the failure message carries both files between CAPABILITY-MATRIX markers.
*/

function capabilityMatrix(): array
{
    static $matrix = null;

    return $matrix ??= CapabilityMatrix::build(base_path());
}

test('T-CAP-01 the committed capability matrix matches the contracts, routes, handlers, navigation and tests', function () {
    $matrix = capabilityMatrix();
    $json = json_encode($matrix, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    $section = CapabilityMatrix::markdown($matrix);
    $docPath = base_path(CapabilityMatrix::DOC);
    $doc = (string) file_get_contents($docPath);
    $start = strpos($doc, CapabilityMatrix::START);
    $end = strpos($doc, CapabilityMatrix::END);
    expect($start)->not->toBeFalse('The document lost its generated-section markers')
        ->and($end)->toBeGreaterThan((int) $start);
    $newDoc = substr($doc, 0, (int) $start).$section.substr($doc, (int) $end + strlen(CapabilityMatrix::END));

    if (getenv('CAPABILITY_MATRIX_WRITE') === '1') {
        file_put_contents(base_path(CapabilityMatrix::JSON), $json);
        file_put_contents($docPath, $newDoc);
    }

    $stale = (string) file_get_contents(base_path(CapabilityMatrix::JSON)) !== $json || ($doc !== $newDoc && getenv('CAPABILITY_MATRIX_WRITE') !== '1');
    // Without PHP at hand, the failure message carries both generated files (JSON map, gzip, base64) between markers.
    expect($stale)->toBeFalse('Stale contracts/capability-matrix.json or docs/BACKEND-CAPABILITY-MATRIX.md: regenerate with CAPABILITY_MATRIX_WRITE=1'
        ."\nCAPABILITY-MATRIX-BEGIN\n".chunk_split(base64_encode((string) gzencode(json_encode([
            CapabilityMatrix::JSON => $json, CapabilityMatrix::DOC => $newDoc,
        ], JSON_THROW_ON_ERROR), 9)), 100, "\n").'CAPABILITY-MATRIX-END');
})->group('T-CAP-01');

test('T-CAP-01 every contract action and page is implemented, browser-only or listed for a later slice', function () {
    $matrix = capabilityMatrix();

    $missing = collect([...$matrix['pages'], ...$matrix['actions']])->where('status', 'missing')->pluck('id')->all();
    expect($missing)->toBe([]);

    foreach ($matrix['actions'] as $a) {
        foreach ($a['endpoints'] as $e) {
            if ($e['registered']) {
                expect($e['controller'])->not->toBeNull("{$a['id']} {$e['method']} {$e['uri']} has no handler");
                if (! in_array($a['permission'], ['guest', 'public'], true)) {
                    $signedIn = array_filter($e['middleware'], fn ($m) => $m === 'auth' || str_starts_with($m, 'auth:'));
                    expect($signedIn)->not->toBe([], "{$a['id']} {$e['method']} {$e['uri']} is reachable without signing in");
                }
            }
        }
        foreach ($a['tests'] as $id => $files) {
            expect($files)->not->toBe([], "{$a['id']} names {$id}, which has no test");
        }
    }
})->group('T-CAP-01');

test('T-CAP-01 the contract route forms expand to concrete endpoints', function () {
    expect(CapabilityMatrix::expand('POST|PATCH', '/suppliers[/{supplier}]'))->toBe([['POST', '/suppliers'], ['PATCH', '/suppliers/{supplier}']])
        ->and(CapabilityMatrix::expand('GET', '/projects/{project}[/{stage}]'))->toBe([['GET', '/projects/{project}'], ['GET', '/projects/{project}/{stage}']])
        ->and(CapabilityMatrix::expand('GET', '/stock[/{product}] | /stock/records[/{record}]'))->toBe([
            ['GET', '/stock'], ['GET', '/stock/{product}'], ['GET', '/stock/records'], ['GET', '/stock/records/{record}'],
        ])
        ->and(CapabilityMatrix::expand('DELETE', '/x/{y}'))->toBe([['DELETE', '/x/{y}']]);
})->group('T-CAP-01');

test('T-CAP-01 Pengguna is reachable only by the owner, from the account menu, behind a password confirmation', function () {
    $page = collect(capabilityMatrix()['pages'])->firstWhere('screen', 'Pengguna');

    expect($page)->not->toBeNull()
        ->and($page['access'])->toBe(['guest' => false, 'owner' => 'yes', 'admin' => 'no'])
        ->and(collect($page['menu'])->pluck('menu')->all())->toBe(['Account menu'])
        ->and($page['endpoints'][0]['middleware'])->toContain('password.confirm')
        ->and($page['status'])->toBe('implemented');
})->group('T-CAP-01');

test('T-CAP-01 Laporan, Riwayat aktivitas, and Wayfinder camelCase report routes are resolved in the matrix', function () {
    $matrix = capabilityMatrix();
    $pages = collect($matrix['pages'])->keyBy('id');
    $actions = collect($matrix['actions'])->keyBy('id');

    expect($pages['S-60']['menu'])->toHaveCount(4)
        ->and($pages['S-60']['frontend'])->toContain('resources/js/pages/reports/show.tsx')
        ->and($pages['S-74']['menu'])->not->toBe([])
        ->and($pages['S-74']['frontend'])->toContain('resources/js/pages/settings/activity.tsx')
        ->and($actions['A-RPT-03']['frontend'])->toContain('resources/js/lib/navigation.ts')
        ->and($actions['A-RPT-05']['frontend'])->toContain('resources/js/lib/navigation.ts')
        ->and($actions['A-AUD-01']['frontend'])->toContain('resources/js/lib/navigation.ts')
        ->and($actions['A-AUD-01']['frontend'])->toContain('resources/js/pages/settings/activity.tsx');
})->group('T-CAP-01');
