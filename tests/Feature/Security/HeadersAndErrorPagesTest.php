<?php

use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

/*
| T-SEC-05: the headers of docs/06-TEST-SECURITY.md §7 on every response, HSTS only in production, APP_DEBUG off
| by default, error pages that show only the reference code, and logs without request bodies or secrets.
*/

function assertSecurityHeaders($response): void
{
    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'same-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()')
        ->assertHeader('X-Request-Id');
}

beforeEach(function () {
    Route::middleware('web')->group(function () {
        Route::get('/__test/abort/{status}', fn (int $status) => abort($status, 'Detail rahasia '.$status));
        Route::post('/__test/crash', fn () => throw new RuntimeException('Detail rahasia di server'));
    });
});

test('every response carries the security headers', function () {
    $user = User::factory()->create();

    foreach (['/login', '/up', '/version', '/tidak-ada'] as $uri) {
        assertSecurityHeaders($this->get($uri));
    }
    assertSecurityHeaders($this->actingAs($user)->get('/dashboard'));
    $this->post('/__test/crash')->assertHeader('X-Content-Type-Options', 'nosniff');
})->group('T-SEC-05');

test('authenticated pages are not cached', function () {
    $response = $this->actingAs(User::factory()->create())->get('/dashboard');

    expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
})->group('T-SEC-05');

test('HSTS is sent only in production over HTTPS, without subdomains or preload', function () {
    $this->get('/login')->assertHeaderMissing('Strict-Transport-Security');

    app()['env'] = 'production';
    $response = $this->get('https://localhost/login');
    app()['env'] = 'testing';

    $response->assertHeader('Strict-Transport-Security', 'max-age=31536000');
})->group('T-SEC-05');

test('debug mode is off unless explicitly enabled', function () {
    expect(file_get_contents(config_path('app.php')))->toContain("'debug' => (bool) env('APP_DEBUG', false)");
    expect(config('app.debug'))->toBeFalse();
    expect(file_get_contents(base_path('.env.example')))->toContain("APP_ENV=production\n")->toContain("APP_DEBUG=false\n");
})->group('T-SEC-05');

test('the error pages are Indonesian and show only the reference code', function (int $status, string $title) {
    $response = $this->withHeaders(['X-Request-Id' => 'ref-abcdef12'])->get("/__test/abort/{$status}");

    $response->assertStatus($status)
        ->assertSee($title)
        ->assertSee('Kode referensi')
        ->assertSee('<span data-reference>ref-abcdef12</span>', false)
        ->assertDontSee('Detail rahasia')
        ->assertDontSee('vendor/')
        ->assertDontSee('Exception');
    expect($response->headers->get('X-Request-Id'))->toBe('ref-abcdef12');
})->with([
    [403, 'Akses ditolak'],
    [404, 'Halaman tidak ditemukan'],
    [419, 'Sesi berakhir'],
    [429, 'Terlalu banyak permintaan'],
    [503, 'Sedang tidak tersedia'],
])->group('T-SEC-05');

test('a server error shows the reference code and nothing of the exception', function () {
    $response = $this->post('/__test/crash');

    $response->assertStatus(500)
        ->assertSee('Terjadi kesalahan')
        ->assertSee('<span data-reference>'.$response->headers->get('X-Request-Id').'</span>', false)
        ->assertDontSee('Detail rahasia')
        ->assertDontSee('RuntimeException');
})->group('T-SEC-05');

test('an invalid incoming request ID is replaced', function () {
    $id = $this->withHeaders(['X-Request-Id' => '<script>'])->get('/up')->headers->get('X-Request-Id');

    expect($id)->toMatch('/^[0-9A-HJKMNP-TV-Z]{26}$/');
})->group('T-SEC-05');

test('/up checks the database without a session and /version returns the build', function () {
    $up = $this->get('/up');
    $up->assertOk()->assertSeeText('OK');
    expect(collect($up->headers->getCookies())->map->getName()->all())->toBe([]);

    // CI sets APP_VERSION for the whole job, which overrides phpunit.xml: pin the value here.
    config(['app.version' => 'test-sha']);
    $this->get('/version')->assertOk()->assertExactJson(['version' => 'test-sha']);
})->group('T-SEC-05');

test('logs hold the request ID but no request bodies, passwords or tokens', function () {
    $log = storage_path('logs/t-sec-05.log');
    File::delete($log);
    config(['logging.channels.t-sec-05' => ['driver' => 'single', 'path' => $log, 'level' => 'debug'], 'logging.default' => 't-sec-05']);

    $this->post('/__test/crash', ['password' => 'kata-sandi-rahasia', '_token' => 'token-rahasia', 'catatan' => 'isi-dokumen-rahasia'])->assertStatus(500);

    $content = File::get($log);
    File::delete($log);
    expect($content)->toContain('request_id')
        ->not->toContain('kata-sandi-rahasia')
        ->not->toContain('token-rahasia')
        ->not->toContain('isi-dokumen-rahasia');
})->group('T-SEC-05');

test('production logs go to stderr at warning level', function () {
    $example = file_get_contents(base_path('.env.example'));

    expect($example)->toContain('LOG_CHANNEL=stderr')->toContain('LOG_LEVEL=warning');
})->group('T-SEC-05');
