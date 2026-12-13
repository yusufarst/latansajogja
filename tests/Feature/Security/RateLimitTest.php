<?php

use App\Models\User;

/*
| T-SEC-03 (rate limits of docs/06-TEST-SECURITY.md §7): search 60 a minute, scan lookup 120, finalize 30, downloads and
| previews 120 per user, and the Excel import preview 10 an hour per user (A-IMP-02). Sign-in and the 2FA challenge (5 a minute) are in SessionCsrfThrottleTest. Each limit has its
| own counter, so a busy search never blocks a download; the 429 answer says how long to wait.
*/

/** @return array<string, array{0: string, 1: string, 2: int}> */
dataset('limits', [
    'search' => ['GET', '/search?q=ab', 60],
    'scan lookup' => ['GET', '/products/lookup?code=0012345678905', 120],
    'finalize one document' => ['POST', '/documents/999999/finalize', 30],
    'download a document' => ['GET', '/documents/999999/download', 120],
    'preview a document' => ['GET', '/documents/999999/preview', 120],
    'view an upload' => ['GET', '/attachments/999999', 120],
    'ZIP of the project documents' => ['GET', '/projects/999999/documents/zip', 20],
    'confirm a receipt' => ['POST', '/deliveries/999999/receipt', 60],
    'record a payment' => ['POST', '/invoices/999999/payments', 60],
    // S18: the preview parses a whole file, so its allowance is per hour, not per minute (docs/06-TEST-SECURITY.md §7).
    'import preview' => ['POST', '/imports/preview', 10],
]);

test('each limit answers 429 THROTTLED with the waiting time right after its allowance', function (string $method, string $url, int $limit) {
    $this->actingAs(User::factory()->owner()->create());

    foreach (range(1, $limit) as $i) {
        expect($this->json($method, $url)->getStatusCode())->not->toBe(429, "request {$i} of {$limit}");
    }
    $response = $this->json($method, $url);

    $response->assertStatus(429)->assertHeader('Retry-After');
    $seconds = (int) $response->headers->get('Retry-After');
    expect($response->json('error.code'))->toBe('THROTTLED')
        ->and($response->json('error.message'))->toBe("Terlalu banyak permintaan. Coba lagi dalam {$seconds} detik.")
        ->and($response->json('error.reference'))->toBe($response->headers->get('X-Request-Id'));

    // A page request gets the Indonesian error page with the same wait, never the framework's English text.
    $page = $this->get($url);
    if ($method === 'GET') {
        $page->assertStatus(429)->assertSee('Terlalu banyak permintaan')->assertSee('Kode referensi')->assertDontSee('Too Many Attempts');
    }

    // The window passes and the counter starts again.
    $this->travel($seconds + 1)->seconds();
    expect($this->json($method, $url)->getStatusCode())->not->toBe(429);
})->with('limits')->group('T-SEC-03');

test('every limit counts only its own routes and only its own user', function () {
    $this->actingAs(User::factory()->owner()->create());
    foreach (range(1, 61) as $_) {
        $this->getJson('/search?q=ab');
    }
    $this->getJson('/search?q=ab')->assertStatus(429);

    // The other limits are untouched: a scan lookup, a download and a finalize are all answered.
    foreach ([['GET', '/products/lookup?code=1234'], ['GET', '/documents/999999/download'], ['POST', '/documents/999999/finalize'], ['POST', '/deliveries/999999/receipt']] as [$method, $url]) {
        expect($this->json($method, $url)->getStatusCode())->not->toBe(429, $url);
    }

    // Another user has a counter of their own.
    $this->actingAs(User::factory()->admin()->create());
    expect($this->getJson('/search?q=ab')->getStatusCode())->not->toBe(429);
})->group('T-SEC-03');

test('finalizing one document and finalizing a selection share one allowance of 30 a minute', function () {
    $this->actingAs(User::factory()->owner()->create());
    foreach (range(1, 15) as $_) {
        $this->postJson('/documents/999999/finalize');
        $this->postJson('/projects/999999/documents/finalize');
    }

    $this->postJson('/documents/999999/finalize')->assertStatus(429);
    $this->postJson('/projects/999999/documents/finalize')->assertStatus(429);
})->group('T-SEC-03');

test('downloads, previews and viewed uploads share one allowance of 120 a minute', function () {
    $this->actingAs(User::factory()->owner()->create());
    foreach (range(1, 40) as $_) {
        $this->getJson('/documents/999999/download');
        $this->getJson('/documents/999999/preview');
        $this->getJson('/attachments/999999');
    }

    $this->getJson('/documents/999999/preview')->assertStatus(429);
    $this->getJson('/attachments/999999')->assertStatus(429);
})->group('T-SEC-03');

test('no route uses a numeric throttle, which would share one counter across routes', function () {
    foreach (['routes', 'app'] as $dir) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($dir)));
        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                expect(preg_match('/throttle:\d/', (string) file_get_contents($file->getPathname())))->toBe(0, $file->getPathname());
            }
        }
    }
})->group('T-SEC-03');
