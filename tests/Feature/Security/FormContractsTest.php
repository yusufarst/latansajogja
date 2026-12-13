<?php

use App\Domain\Purchases\PurchaseWriter;
use App\Enums\Capability;
use Illuminate\Support\Facades\Route;
use Tests\Support\CapabilityMatrix;
use Tests\Support\FormContracts;

/*
| T-CAP-02: the form contract (contracts/forms.json, COMMON-GAP-002) is current with the validation in the code: every
| registered POST, PUT, PATCH and DELETE route has an entry with its fields (type, required, limits, conditions, rules)
| and custom messages, and nothing the reader meets is left unresolved. A changed rule fails here until the contract is
| regenerated with: FORMS_CONTRACT_WRITE=1 php artisan test --filter=T-CAP-02
| Without PHP at hand, the failure message carries the generated file (gzip, base64) between FORMS-CONTRACT markers.
*/

function formContract(): array
{
    static $contract = null;

    return $contract ??= FormContracts::build(base_path(), fn (string $key) => (string) trans($key, [], 'id'));
}

function formContractJson(): string
{
    return json_encode(formContract(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
}

/** @return array<string, array<string, mixed>> "METHOD /uri" => form */
function formsByRoute(): array
{
    $out = [];
    foreach (json_decode(formContractJson(), true, flags: JSON_THROW_ON_ERROR)['forms'] as $form) {
        $out[$form['method'].' '.$form['uri']] = $form;
    }

    return $out;
}

test('T-CAP-02 the committed form contract matches the validation in the code', function () {
    $json = formContractJson();
    if (getenv('FORMS_CONTRACT_WRITE') === '1') {
        file_put_contents(base_path(FormContracts::JSON), $json);
    }
    $committed = is_file(base_path(FormContracts::JSON)) ? (string) file_get_contents(base_path(FormContracts::JSON)) : '';

    expect($committed === $json)->toBeTrue(
        "Stale contracts/forms.json: regenerate with FORMS_CONTRACT_WRITE=1 php artisan test --filter=T-CAP-02\n"
        ."FORMS-CONTRACT-BEGIN\n".chunk_split(base64_encode((string) gzencode($json, 9)), 100, "\n").'FORMS-CONTRACT-END'
    );
})->group('T-CAP-02');

test('T-CAP-02 every write route has an entry and every rule is read', function () {
    $routes = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        foreach (array_intersect(['POST', 'PUT', 'PATCH', 'DELETE'], $route->methods()) as $method) {
            $routes[] = $method.' /'.ltrim($route->uri(), '/');
        }
    }
    sort($routes);
    $forms = formsByRoute();
    $keys = array_keys($forms);
    sort($keys);

    expect($keys)->toBe($routes);
    foreach ($forms as $route => $form) {
        expect($form['unresolved'])->toBe([], "{$route}: the form contract cannot read this validation");
        if ($form['actions'] !== []) {
            expect($form['handler'])->not->toBe('Closure', "{$route} serves a contract action from a closure");
        }
        foreach ($form['fields'] as $field => $f) {
            foreach ($f['variants'] ?? [$f] as $variant) {
                expect($variant)->toHaveKeys(['type', 'format', 'required', 'nullable', 'conditions', 'limits', 'when', 'source', 'rules'], "{$route} {$field}");
            }
        }
    }
})->group('T-CAP-02');

test('T-CAP-02 every registered write endpoint of a contract action is in the form contract under that action', function () {
    $served = [];
    foreach (formsByRoute() as $form) {
        foreach ($form['actions'] as $id) {
            $served[$id][] = $form['method'].' '.preg_replace('/\{[^}]+\}/', '{}', $form['uri']);
        }
    }
    $registered = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        foreach ($route->methods() as $method) {
            $registered[$method.' '.preg_replace('/\{[^}]+\}/', '{}', '/'.ltrim($route->uri(), '/'))] = true;
        }
    }

    $missing = [];
    foreach (contract('actions')['actions'] as $action) {
        foreach (CapabilityMatrix::expand((string) ($action['method'] ?? ''), (string) ($action['route'] ?? '')) as [$method, $uri]) {
            $endpoint = strtoupper(trim($method)).' '.preg_replace('/\{[^}]+\}/', '{}', $uri);
            if (in_array(strtoupper(trim($method)), ['POST', 'PUT', 'PATCH', 'DELETE'], true) && isset($registered[$endpoint])
                && ! in_array($endpoint, $served[$action['id']] ?? [], true)) {
                $missing[] = "{$action['id']} {$endpoint}";
            }
        }
    }

    expect($missing)->toBe([])->and(count($served))->toBeGreaterThan(50);
})->group('T-CAP-02');

test('T-CAP-02 the reader follows helpers, branches, loops and constants to the real rules', function () {
    $forms = formsByRoute();

    // Inline rules with a custom message; the create branch of a shared helper.
    $client = $forms['POST /clients'];
    expect($client['fields']['name'])->toMatchArray(['type' => 'string', 'required' => true, 'limits' => ['max' => 255]])
        ->and($client['fields'])->not->toHaveKey('version')
        ->and($client['messages']['npwp.regex'])->toBe(__('masterdata.npwp_format'));
    expect($forms['PATCH /clients/{client}']['fields']['version'])->toMatchArray(['type' => 'integer', 'required' => true]);

    // `$rules +=` decided by the route: create needs the idempotency key, update the version.
    $deliveries = collect($forms)->filter(fn ($f) => $f['handler'] === 'DeliveryController@store')->first();
    expect($deliveries['fields'])->toHaveKey('client_uuid')->not->toHaveKey('version')
        ->and($deliveries['fields']['lines.*.source']['limits']['in'])->toBe(['stock', 'direct']);

    // A static rules method with loops is called; a class constant in a rule is resolved.
    $facts = collect($forms)->filter(fn ($f) => $f['handler'] === 'ProjectFactsController@update')->first();
    expect($facts['fields'])->toHaveKeys(['facts.ppk.nip', 'facts.inspection_team.*.name']);
    $purchase = collect($forms)->filter(fn ($f) => $f['handler'] === 'PurchaseController@store')->first();
    expect($purchase['fields']['lines']['limits']['max'])->toBe(PurchaseWriter::MAX_LINES);

    // A FormRequest with a loop over the capability toggles and a branch on the route.
    $userStore = $forms['POST /settings/users'];
    expect($userStore['validation'])->toStartWith('form request')
        ->and($userStore['fields'])->toHaveKeys(array_keys(Capability::TOGGLES));
})->group('T-CAP-02');
