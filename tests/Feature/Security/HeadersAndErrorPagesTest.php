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

test('every error page offers a way back and tells nothing about the cause', function (int $status) {
    $guest = $this->get("/__test/abort/{$status}");
    $guest->assertStatus($status)->assertSee('Ke halaman Masuk')->assertSee('href="/login"', false)->assertDontSee('Kembali ke Beranda');

    $signedIn = $this->actingAs(User::factory()->owner()->create())->get("/__test/abort/{$status}");
    $signedIn->assertStatus($status)->assertSee('Kembali ke Beranda')->assertSee('href="/dashboard"', false)->assertDontSee('Ke halaman Masuk');
    // Plain Indonesian: a title, one sentence, the reference code and the way back; no stack, no framework name.
    expect($signedIn->getContent())->not->toContain('Illuminate')->not->toContain('Symfony')->not->toContain('Stack trace')->not->toContain('.php');
})->with([403, 404, 419, 429, 500, 503])->group('T-SEC-05', 'T-UI-01');

test('an out-of-scope page and a missing page give the same answer, and the 404 title is not repeated', function () {
    $owner = User::factory()->owner()->create();
    $this->actingAs($owner);

    $missing = $this->get('/projects/999999');
    $missing->assertNotFound()->assertSee('Halaman tidak ditemukan')->assertSee('Alamat ini tidak ada, atau datanya tidak bisa Anda buka.');
    expect(substr_count($missing->getContent(), 'Halaman tidak ditemukan'))->toBe(2); // the title tag and the heading, not the sentence
})->group('T-SEC-05', 'T-UI-01');

test('JSON queries answer errors in Indonesian with the reference code, never the framework default', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $forbidden = $this->getJson('/settings/users');
    $forbidden->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN')->assertJsonPath('error.message', 'Anda tidak punya akses ke halaman ini.');

    $missing = $this->getJson('/documents/999999/download');
    $missing->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
    expect($missing->getContent())->not->toContain('No query results')->not->toContain('App\\Models')->not->toContain('Illuminate');

    foreach ([$forbidden, $missing] as $response) {
        expect($response->json('error.reference'))->toBe($response->headers->get('X-Request-Id'));
    }
})->group('T-SEC-05');

test('a JSON server error and an expired session carry the Indonesian envelope and no detail', function () {
    $crash = $this->postJson('/__test/crash');
    $crash->assertStatus(500)->assertJsonPath('error.code', 'SERVER_ERROR');
    expect($crash->getContent())->not->toContain('Detail rahasia')->not->toContain('RuntimeException');

    // CSRF is skipped while tests run; pretend to be a normal environment for the 419.
    app()['env'] = 'local';
    $this->actingAs(User::factory()->owner()->create());
    $expired = $this->postJson('/clients', ['name' => 'Klien Contoh']);
    app()['env'] = 'testing';
    $expired->assertStatus(419)->assertJsonPath('error.code', 'SESSION_EXPIRED')->assertJsonPath('error.message', 'Sesi Anda berakhir. Masuk lagi, lalu coba lagi.');
    expect($expired->getContent())->not->toContain('CSRF');
})->group('T-SEC-05');

test('no global Content-Security-Policy at release, as in the standard', function () {
    $user = User::factory()->owner()->create();

    foreach (['/login', '/up', '/tidak-ada'] as $uri) {
        $this->get($uri)->assertHeaderMissing('Content-Security-Policy');
    }
    $this->actingAs($user)->get('/dashboard')->assertHeaderMissing('Content-Security-Policy');
})->group('T-SEC-05');

