<?php

use App\Backup\Recoveries;
use App\Backup\Recovery\RecoveryControl;
use App\Backup\Uploads;
use App\Backup\Volume;
use App\Enums\Capability;
use App\Models\ActivityLog;
use App\Models\BackupDownload;
use App\Models\BackupRecipient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\BackupFixtures;
use Tests\Support\BackupWorld;

/*
| T-BAK-01 (docs/10 §6, §7): S-76 Backup & Pemulihan is the Owner's alone, the key, download and restore actions need a password
| confirmed in the last 5 minutes, and a download link works once, for 10 minutes, in the session that asked for it. The same
| file covers the HTTP side of the copy states (A-BAK-06, A-BAK-07), the recovery key (A-BAK-01, A-BAK-02), the queue
| (A-BAK-03), the upload (A-BAK-09 … A-BAK-13), starting and closing a recovery (A-BAK-14, A-BAK-15) and the maintenance
| gate. The package, recovery and upload libraries are tested with real packages in tests/Backup.
*/

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    $this->admin = User::factory()->admin()->create(['can_purchases' => true, 'can_profit' => true, 'can_import' => true, 'can_reports' => true, 'can_stock_adjust' => true]);
});

/** Replaces the route parameters of a URI with the fixture records. @param  array<string, int|string>  $records */
function backupUrl(string $uri, array $records): string
{
    return '/'.ltrim(str_replace(array_keys($records), array_map('strval', array_values($records)), $uri), '/');
}

/** @return list<array{string, string, string}> name, method, uri of every route of S-76 */
function backupRoutes(): array
{
    $out = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (str_starts_with((string) $route->getName(), 'backups.')) {
            $out[] = [(string) $route->getName(), array_values(array_diff($route->methods(), ['HEAD']))[0], $route->uri()];
        }
    }

    return $out;
}

test('T-BAK-01 every route of S-76 answers 403 to an admin with every toggle and sends a guest to sign in', function () {
    $records = BackupFixtures::matrix($this->owner);
    $routes = backupRoutes();
    expect($routes)->toHaveCount(15);

    foreach ($routes as [$name, $method, $uri]) {
        $url = backupUrl($uri, $records);

        $this->app['auth']->forgetGuards();
        $guest = $this->call($method, $url);
        expect($guest->getStatusCode())->toBe(302, "{$name} guest")->and($guest->headers->get('Location'))->toBe(url('/login'), "{$name} guest");
        $this->app['auth']->forgetGuards();
        expect($this->json($method, $url)->getStatusCode())->toBe(401, "{$name} guest as JSON");

        // A fresh password confirmation does not help: the capability is checked first and is the Owner's alone.
        $this->app['auth']->forgetGuards();
        $admin = $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->call($method, $url);
        expect($admin->getStatusCode())->toBe(403, "{$name} admin")->and($admin->getContent())->not->toContain('latansajogja-');
    }
})->group('T-BAK-01');

test('T-BAK-01 backups.manage is owner-only and S-76 is absent from the navigation of every admin', function () {
    $capability = collect(contract('permissions')['capabilities'])->firstWhere('id', 'backups.manage');
    expect($capability['owner_only'])->toBeTrue()
        ->and($this->admin->hasCapability(Capability::BackupsManage))->toBeFalse()
        ->and($this->owner->hasCapability(Capability::BackupsManage))->toBeTrue();
    // The stricter window of the confirmation is in the contract, not only in the code.
    $window = contract('permissions')['password_confirmation']['stricter_windows'][0];
    expect($window['capability'])->toBe('backups.manage')->and($window['window_minutes'])->toBe(5);

    // The navigation filters on the capabilities of the shared props (navigation.ts): the admin's list lacks the entry.
    $this->actingAs($this->admin)->get('/dashboard')->assertInertia(fn ($page) => $page->where('auth.capabilities', fn ($caps) => ! collect($caps)->contains('backups.manage')));
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn ($page) => $page->where('auth.capabilities', fn ($caps) => collect($caps)->contains('backups.manage')));
})->group('T-BAK-01');

dataset('S-76 actions that need a recent password', [
    'A-BAK-01 Buat kunci pemulihan' => ['post', 'settings/backups/recipients'],
    'A-BAK-02 Ganti kunci pemulihan' => ['put', 'settings/backups/recipients'],
    'A-BAK-04 Simpan ke penyimpanan eksternal' => ['post', 'settings/backups/{backup}/downloads'],
    'A-BAK-09 Mulai unggahan' => ['post', 'settings/backups/uploads'],
    'A-BAK-13 Periksa cadangan' => ['post', 'settings/backups/uploads/{upload}/check'],
    'A-BAK-14 Pulihkan dari cadangan' => ['post', 'settings/backups/recoveries'],
]);

test('T-BAK-01 the key, download, upload and restore actions need a password confirmed in the last 5 minutes', function (string $method, string $uri) {
    $url = backupUrl($uri, BackupFixtures::matrix($this->owner));
    $call = function (?int $confirmedAt) use ($method, $url) {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->owner)->withSession($confirmedAt === null ? [] : ['auth.password_confirmed_at' => $confirmedAt])->json($method, $url, []);
    };

    $never = $call(null);
    $never->assertStatus(423)->assertJsonPath('error.code', 'PASSWORD_CONFIRMATION')->assertJsonPath('error.message', 'Konfirmasi kata sandi Anda dulu (berlaku 5 menit).');
    $call(time() - 301)->assertStatus(423)->assertJsonPath('error.code', 'PASSWORD_CONFIRMATION');
    // Just inside the window the request reaches the action: validation or the action answers, never 423, 403 or 404.
    expect($call(time() - 299)->getStatusCode())->not->toBeIn([423, 403, 404, 401]);
})->with('S-76 actions that need a recent password')->group('T-BAK-01');

test('T-BAK-01 the page itself needs no confirmation and the page asks for the password in place with the standard confirmation', function () {
    $this->actingAs($this->owner)->get('/settings/backups')->assertOk();

    // The same path the page takes: confirm with the account password, then repeat the refused request in the same session.
    $this->flushSession();
    $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->owner);
    $this->postJson('/settings/backups/uploads', ['file_name' => 'a.backup.age', 'size' => 10, 'client_uuid' => (string) Str::uuid()])->assertStatus(423);
    // The page shows this message in its password dialog: in Indonesian, never the framework's English default.
    $this->postJson('/user/confirm-password', ['password' => 'wrong-password'])->assertStatus(422)->assertJsonPath('errors.password.0', 'Kata sandi salah.');
    $this->postJson('/settings/backups/uploads', ['file_name' => 'a.backup.age', 'size' => 10, 'client_uuid' => (string) Str::uuid()])->assertStatus(423);
    $this->postJson('/user/confirm-password', ['password' => 'password'])->assertSuccessful();
    $this->postJson('/settings/backups/uploads', ['file_name' => 'a.backup.age', 'size' => 10, 'client_uuid' => (string) Str::uuid()])->assertCreated();
})->group('T-BAK-01');

test('T-BAK-01 a download link is single-use, lasts 10 minutes, belongs to the session that asked and says no-store', function () {
    $package = BackupFixtures::package('manual', now()->subHour(), 3000);
    $cookie = config('session.cookie');
    $sessionA = Str::random(40);
    $ask = function (string $session) use ($package, $cookie) {
        $this->app['auth']->forgetGuards();

        // JSON calls of the test client send no cookies unless asked to: the session id is what the link is bound to.
        return $this->actingAs($this->owner)->withCredentials()->withCookie($cookie, $session)->withSession(['auth.password_confirmed_at' => time()])
            ->postJson("/settings/backups/{$package->id}/downloads");
    };
    // `$json` false is a browser navigation (the link of the page); true asks for the JSON error of the contract.
    $fetch = function (string $url, string $session, bool $json = true) use ($cookie) {
        $this->app['auth']->forgetGuards();
        $request = $this->actingAs($this->owner)->withCredentials()->withCookie($cookie, $session);

        return $json ? $request->getJson($url) : $request->get($url);
    };

    $created = $ask($sessionA)->assertCreated();
    $url = $created->json('url');
    $token = Str::after($url, 'token=');
    $created->assertJsonPath('fileName', $package->file_name)->assertJsonPath('sizeBytes', 3000)->assertJsonPath('sha256', $package->sha256)->assertJsonPath('expiresInSeconds', 600);
    expect($url)->toStartWith("/settings/backups/{$package->id}/download?token=")->and(strlen($token))->toBeGreaterThanOrEqual(43);
    // Only the hash of the token is stored; the link itself exists nowhere on the server.
    $row = BackupDownload::query()->sole();
    expect($row->token_hash)->toBe(hash('sha256', $token))->and(json_encode(DB::table('backup_downloads')->get()))->not->toContain($token)
        ->and($row->expires_at->isBetween(now()->addMinutes(9), now()->addMinutes(10)->addSeconds(5)))->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'A-BAK-04')->count())->toBe(1);

    // Another browser session of the same Owner, a wrong token and a missing token all get the same answer, and none spends the link.
    $fetch($url, Str::random(40))->assertStatus(410)->assertJsonPath('error.code', 'DOWNLOAD_EXPIRED');
    $fetch("/settings/backups/{$package->id}/download?token=".Str::random(43), $sessionA)->assertStatus(410);
    $fetch("/settings/backups/{$package->id}/download", $sessionA)->assertStatus(410);
    expect(BackupDownload::query()->sole()->used_at)->toBeNull()->and(ActivityLog::query()->where('action', 'A-BAK-05')->count())->toBe(0);

    // A browser that opens a refused link goes back to where it came from with the contract's message, and the link stays unspent.
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->owner)->withCookie($cookie, Str::random(40))->from('/settings/backups')->get($url)->assertStatus(303)->assertRedirect('/settings/backups');
    expect(BackupDownload::query()->sole()->used_at)->toBeNull();

    // The session that asked gets the file: a server-made attachment name, no caching, no sniffing, every byte.
    $response = $fetch($url, $sessionA, false)->assertOk();
    expect($response->headers->get('Content-Disposition'))->toBe('attachment; filename="'.$package->file_name.'"')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Content-Type'))->toBe('application/octet-stream')
        ->and((int) $response->headers->get('Content-Length'))->toBe(3000)
        ->and(hash('sha256', $response->streamedContent()))->toBe($package->sha256);
    $log = ActivityLog::query()->where('action', 'A-BAK-05')->sole();
    expect($log->user_id)->toBe($this->owner->id)->and($log->ip_address)->toBe('127.0.0.1')->and($log->subject_id)->toBe($package->id);

    // Single-use: the same link, from the same session, is spent.
    $fetch($url, $sessionA)->assertStatus(410)->assertJsonPath('error.message', 'Tautan unduhan sudah dipakai atau kedaluwarsa. Buat tautan baru.');
    expect(ActivityLog::query()->where('action', 'A-BAK-05')->count())->toBe(1);

    // A new link expires after 10 minutes, unused.
    $second = $ask($sessionA)->assertCreated()->json('url');
    $this->travel(601)->seconds();
    $fetch($second, $sessionA)->assertStatus(410);
    $this->travelBack();
    // Expiry is stored and compared to the second: freeze the clock on a whole second, so that crossing a second boundary
    // between creating the link and travelling cannot turn 599 seconds into 600.
    $this->freezeSecond();
    $third = $ask($sessionA)->assertCreated()->json('url');
    $this->travel(599)->seconds();
    $fetch($third, $sessionA)->assertOk();
    $this->travelBack();
})->group('T-BAK-01');

test('T-BAK-01 a link is refused for a package that is gone, unverified or whose file changed size', function () {
    $session = ['auth.password_confirmed_at' => time()];
    $gone = BackupFixtures::package('daily', now()->subDays(2));
    unlink(Volume::packagePath($gone->file_name));
    $this->actingAs($this->owner)->withSession($session)->postJson("/settings/backups/{$gone->id}/downloads")->assertNotFound();

    $removed = BackupFixtures::package('daily', now()->subDays(3), 100, ['removed_at' => now()]);
    $this->actingAs($this->owner)->withSession($session)->postJson("/settings/backups/{$removed->id}/downloads")->assertNotFound();

    $truncated = BackupFixtures::package('daily', now()->subDays(4), 100);
    file_put_contents(Volume::packagePath($truncated->file_name), 'short');
    $this->actingAs($this->owner)->withSession($session)->postJson("/settings/backups/{$truncated->id}/downloads")->assertNotFound();
    expect(BackupDownload::query()->count())->toBe(0);
})->group('T-BAK-01');

test('T-BAK-01 the key: only the public recipient is stored and a private key is never kept, echoed or logged', function () {
    $pair = BackupWorld::newKey();
    $other = BackupWorld::newKey();
    $send = fn (string $method, string $recipient) => $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()])
        ->json($method, '/settings/backups/recipients', ['recipient' => $recipient]);

    // A private key pasted by mistake, a malformed key and a well-formed one that age rejects: refused, nothing stored, nothing echoed.
    foreach ([$pair['secret'], 'age1abc', 'age1'.str_repeat('q', 58), ''] as $bad) {
        $response = $send('post', $bad)->assertStatus(422);
        expect($response->getContent())->not->toContain($pair['secret']);
    }
    $send('put', $pair['recipient'])->assertStatus(409)->assertJsonPath('error.code', 'BACKUP_NO_KEY');
    expect(BackupRecipient::query()->count())->toBe(0);

    $created = $send('post', $pair['recipient'])->assertCreated();
    $fingerprint = BackupRecipient::fingerprintOf($pair['recipient']);
    $created->assertJsonPath('recipient.fingerprint', $fingerprint)->assertJsonPath('message', 'Kunci pemulihan dibuat. Cadangan pertama bisa dibuat sekarang.');
    expect($fingerprint)->toMatch('/^[0-9A-F]{4}(-[0-9A-F]{4}){3}$/')->and(BackupRecipient::active()->recipient)->toBe($pair['recipient']);
    $send('post', $other['recipient'])->assertStatus(409)->assertJsonPath('error.code', 'RECIPIENT_EXISTS');

    // Replacing retires the old key (its packages still name its fingerprint) and activates the new one.
    $package = BackupFixtures::package();
    $send('put', $pair['recipient'])->assertStatus(409)->assertJsonPath('error.code', 'RECIPIENT_EXISTS');
    $send('put', $other['recipient'])->assertOk()->assertJsonPath('recipient.fingerprint', BackupRecipient::fingerprintOf($other['recipient']));
    expect(BackupRecipient::query()->count())->toBe(2)->and(BackupRecipient::query()->whereNull('retired_at')->count())->toBe(1)
        ->and(BackupRecipient::active()->recipient)->toBe($other['recipient'])
        ->and(BackupRecipient::query()->where('recipient', $pair['recipient'])->value('retired_at'))->not->toBeNull()
        ->and($package->refresh()->recipient_fingerprint)->not->toBe(BackupRecipient::fingerprintOf($other['recipient']));
    $changes = ActivityLog::query()->where('action', 'A-BAK-02')->sole()->changes;
    expect($changes['fingerprint'])->toBe([$fingerprint, BackupRecipient::fingerprintOf($other['recipient'])]);

    // The private keys exist nowhere on the server: not in a table, not in the log, not in the session.
    foreach (['backup_recipients', 'backup_packages', 'backup_downloads', 'activity_log', 'ops_requests', 'system_runs', 'sessions'] as $table) {
        expect(json_encode(DB::table($table)->get()))->not->toContain('AGE-SECRET-KEY')->not->toContain($pair['secret'])->not->toContain($other['secret']);
    }
    expect(json_encode(session()->all()))->not->toContain('AGE-SECRET-KEY');
})->group('T-BAK-01');

test('T-BAK-01 a private key sent to a check is read into memory only: refused with the key as input, never flashed back', function () {
    $pair = BackupWorld::newKey();
    $upload = BackupFixtures::upload($this->owner);
    // As a form (not JSON): a refusal goes back with a message; the input must not be flashed for the next page.
    $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()])
        ->from('/settings/backups')->post("/settings/backups/uploads/{$upload['id']}/check", ['key' => $pair['secret']])->assertRedirect('/settings/backups');
    expect(json_encode(session()->all()))->not->toContain($pair['secret'])->not->toContain('AGE-SECRET-KEY');

    $response = $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()])
        ->postJson("/settings/backups/uploads/{$upload['id']}/check", ['key' => 'not a key']);
    $response->assertStatus(422)->assertJsonPath('error.code', 'PACKAGE_WRONG_KEY');
    expect($response->getContent())->not->toContain('not a key');
    foreach (['activity_log', 'ops_requests', 'system_runs'] as $table) {
        expect(json_encode(DB::table($table)->get()))->not->toContain($pair['secret']);
    }
})->group('T-BAK-01');

test('T-BAK-01 Cadangkan sekarang needs a recovery key, queues one request and answers a retry with the first', function () {
    $send = fn (?string $uuid = null) => $this->actingAs($this->owner)->postJson('/settings/backups', ['client_uuid' => $uuid ?? (string) Str::uuid()]);

    $send()->assertStatus(409)->assertJsonPath('error.code', 'BACKUP_NO_KEY')->assertJsonPath('error.message', 'Belum ada kunci pemulihan. Buat kunci pemulihan dulu; tanpa kunci tidak ada cadangan yang dibuat.');
    expect(DB::table('ops_requests')->count())->toBe(0);
    $this->actingAs($this->owner)->postJson('/settings/backups', [])->assertStatus(422);

    BackupFixtures::recipient();
    $uuid = (string) Str::uuid();
    $first = $send($uuid)->assertStatus(202)->json('request');
    expect($first['status'])->toBe('queued')->and($first['repeated'])->toBeFalse()
        ->and(DB::table('ops_requests')->where('kind', 'backup')->where('status', 'queued')->count())->toBe(1)
        ->and(DB::table('ops_requests')->value('requested_by'))->toBe($this->owner->id);

    // A retry (same client_uuid) is the same request; another click while one waits is refused in the contract's words.
    $again = $send($uuid)->assertOk()->json('request');
    expect($again['id'])->toBe($first['id'])->and($again['repeated'])->toBeTrue()->and(DB::table('ops_requests')->count())->toBe(1);
    $send()->assertStatus(409)->assertJsonPath('error.code', 'OPS_BUSY')->assertJsonPath('error.message', 'Proses lain sedang berjalan.');
    expect(DB::table('ops_requests')->count())->toBe(1);
})->group('T-BAK-01');

test('T-BAK-01 a copy state is recorded only after its check, never skipped and never taken back', function () {
    $package = BackupFixtures::package('manual', now()->subHour(), 4096);
    $url = "/settings/backups/{$package->id}/copy";
    $post = fn (string $path, array $body = []) => $this->actingAs($this->owner)->postJson($path, $body);
    $matched = fn (string $method, ?string $sha = null, ?int $size = null) => ['state' => 'matched', 'method' => $method, 'sha256' => $sha ?? $package->sha256, 'size' => $size ?? 4096];

    // A matched claim needs the package's own hash and size: a wrong hash or size records nothing.
    $post($url, $matched('file', str_repeat('0', 64)))->assertStatus(422)->assertJsonPath('error.code', 'COPY_MISMATCH')
        ->assertJsonPath('error.message', 'Salinan tidak cocok dengan cadangan. Salin ulang file ini lalu periksa lagi.');
    $post($url, $matched('file', null, 4095))->assertStatus(422)->assertJsonPath('error.code', 'COPY_MISMATCH');
    $post($url, ['state' => 'matched', 'method' => 'file'])->assertStatus(422);
    expect($package->refresh()->copy_state)->toBe('none');

    // Nothing before its check: no confirmation before a match, no write claimed by a picked file, no stream match before the write.
    $post("{$url}/confirm")->assertStatus(409);
    $post($url, ['state' => 'written', 'method' => 'file'])->assertStatus(422);
    $post($url, $matched('stream'))->assertStatus(409);
    $post($url, ['state' => 'written', 'method' => 'other'])->assertStatus(422);
    expect($package->refresh()->copy_state)->toBe('none');

    $post($url, ['state' => 'written', 'method' => 'stream'])->assertOk()->assertJsonPath('copyState', 'written')->assertJsonPath('message', null);
    $post($url, $matched('stream'))->assertOk()->assertJsonPath('copyState', 'matched');
    expect($package->refresh()->copy_state)->toBe('matched')->and($package->copy_method)->toBe('stream')->and($package->copy_written_at)->not->toBeNull()->and($package->copy_matched_at)->not->toBeNull();
    // A state never goes back: a repeated write claim leaves the later state.
    $post($url, ['state' => 'written', 'method' => 'stream'])->assertOk()->assertJsonPath('copyState', 'matched');
    $post("{$url}/confirm")->assertOk()->assertJsonPath('copyState', 'confirmed');
    $post($url, $matched('file'))->assertOk()->assertJsonPath('copyState', 'confirmed');
    $post("{$url}/confirm")->assertOk()->assertJsonPath('copyState', 'confirmed');
    $package->refresh();
    expect($package->copy_state)->toBe('confirmed')->and($package->copy_confirmed_by)->toBe($this->owner->id)->and($package->copy_confirmed_at)->not->toBeNull();
    expect(ActivityLog::query()->where('action', 'A-BAK-06')->count())->toBe(2)->and(ActivityLog::query()->where('action', 'A-BAK-07')->count())->toBe(1);

    // A file the Owner picked after saving it by any means proves a match from nothing (the fallback of every browser).
    $other = BackupFixtures::package('daily', now()->subHours(2), 100);
    $post("/settings/backups/{$other->id}/copy", ['state' => 'matched', 'method' => 'file', 'sha256' => $other->sha256, 'size' => 100])->assertOk()->assertJsonPath('copyState', 'matched');
    expect($other->refresh()->copy_method)->toBe('file');
    $this->actingAs($this->owner)->postJson('/settings/backups/999999/copy', ['state' => 'written', 'method' => 'stream'])->assertNotFound();
})->group('T-BAK-01');

test('T-BAK-01 an upload belongs to its owner, takes chunks that match their hash and joins them only when all are there', function () {
    $body = random_bytes(40);
    $chunk = fn (string $id, int $index, string $content, ?string $sha = null) => $this->actingAs($this->owner)->call(
        'PUT', "/settings/backups/uploads/{$id}/chunks/{$index}", [], [], [], ['HTTP_X_CHUNK_SHA256' => $sha ?? hash('sha256', $content), 'CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], $content,
    );
    $start = fn (string $uuid) => $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()])
        ->postJson('/settings/backups/uploads', ['file_name' => '../../etc/cadangan terbaru.backup.age', 'size' => 40, 'client_uuid' => $uuid]);

    $uuid = (string) Str::uuid();
    $started = $start($uuid)->assertCreated();
    $id = $started->json('upload.id');
    expect($id)->toMatch('/^\d{10,18}$/')->and($started->json('upload.fileName'))->toBe('cadangan terbaru.backup.age')->and($started->json('upload.totalChunks'))->toBe(1)
        ->and($started->json('upload.status'))->toBe('receiving');
    // A retry of the start resumes the same upload.
    $start($uuid)->assertSuccessful()->assertJsonPath('upload.id', $id);

    // A chunk that does not match its hash, or the declared size, or is outside the upload, is refused and kept nowhere.
    $chunk($id, 0, $body, str_repeat('a', 64))->assertStatus(422)->assertJsonPath('error.code', 'PACKAGE_CORRUPT');
    $chunk($id, 0, 'short')->assertStatus(422)->assertJsonPath('error.code', 'PACKAGE_CORRUPT');
    $chunk($id, 5, $body)->assertStatus(422)->assertJsonPath('error.code', 'PACKAGE_INVALID');
    expect(Uploads::received($id))->toBe([]);
    $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()])->postJson("/settings/backups/uploads/{$id}/complete")->assertStatus(422)->assertJsonPath('error.code', 'PACKAGE_CORRUPT');

    $chunk($id, 0, $body)->assertOk()->assertJsonPath('received', [0]);
    $chunk($id, 0, $body)->assertOk()->assertJsonPath('received', [0]);
    $done = $this->actingAs($this->owner)->postJson("/settings/backups/uploads/{$id}/complete")->assertOk();
    $done->assertJsonPath('upload.status', 'complete');
    expect(hash_file('sha256', Uploads::path($id).'/package.age'))->toBe(hash('sha256', $body))->and(Uploads::received($id))->toBe([]);
    // A finished upload takes no more chunks.
    $chunk($id, 0, $body)->assertStatus(409);

    // Another account's upload and an unknown one are 404 for the Owner too.
    $foreign = BackupFixtures::upload($this->admin, '1780000000001');
    foreach ([['post', 'complete'], ['delete', ''], ['post', 'check']] as [$method, $suffix]) {
        $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()])
            ->json($method, "/settings/backups/uploads/{$foreign['id']}".($suffix === '' ? '' : "/{$suffix}"), $suffix === 'check' ? ['key' => 'x'] : [])->assertNotFound();
    }
    $chunk($foreign['id'], 0, $body)->assertNotFound();
    $this->actingAs($this->owner)->deleteJson('/settings/backups/uploads/1780000000009')->assertNotFound();

    // The Owner discards an upload that no open recovery uses.
    $this->actingAs($this->owner)->deleteJson("/settings/backups/uploads/{$id}")->assertOk();
    expect(Uploads::find($id))->toBeNull();
    $start((string) Str::uuid())->assertCreated();
    $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()])->postJson('/settings/backups/uploads', ['file_name' => 'a', 'size' => 0, 'client_uuid' => (string) Str::uuid()])->assertStatus(422);
})->group('T-BAK-01');

test('T-BAK-01 a recovery starts only from a checked upload with the typed word, and only a finished one can be closed', function () {
    $start = fn (array $body) => $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()])->postJson('/settings/backups/recoveries', $body);
    $upload = BackupFixtures::upload($this->owner);
    $body = ['upload' => $upload['id'], 'client_uuid' => (string) Str::uuid(), 'mode' => 'recovery', 'confirmation' => 'PULIHKAN'];

    // The typed word is exact and only the recovery needs it; the rehearsal restores nothing live.
    $start([...$body, 'confirmation' => 'pulihkan'])->assertStatus(422)->assertJsonValidationErrors('confirmation');
    $start([...$body, 'confirmation' => ''])->assertStatus(422)->assertJsonValidationErrors('confirmation');
    $start([...$body, 'mode' => 'drop'])->assertStatus(422);
    $start([...$body, 'upload' => 'abc'])->assertStatus(422);
    // An upload that is not found, or is another account's, is 404; one that is not checked is not ready.
    $start([...$body, 'upload' => '1780000000099'])->assertNotFound();
    $foreign = BackupFixtures::upload($this->admin, '1780000000002');
    $start([...$body, 'upload' => $foreign['id']])->assertNotFound();
    $start($body)->assertStatus(409)->assertJsonPath('error.code', 'RECOVERY_NOT_READY');
    $start([...$body, 'mode' => 'rehearsal', 'confirmation' => null])->assertStatus(409)->assertJsonPath('error.code', 'RECOVERY_NOT_READY');
    expect(DB::table('ops_requests')->count())->toBe(0)->and(Recoveries::open())->toBe([]);

    // Closing: unknown is 404, one that is not finished is refused with the contract's reason, a finished one is closed.
    $close = fn (string $id) => $this->actingAs($this->owner)->postJson("/settings/backups/recoveries/{$id}/close");
    $close('20260101000000')->assertNotFound();
    BackupFixtures::recovery('20260601020000', 'failed');
    $close('20260601020000')->assertStatus(409)->assertJsonPath('message', 'Pemulihan belum selesai.');
    BackupFixtures::recovery('20260602020000', 'running');
    $close('20260602020000')->assertStatus(409);
    expect(RecoveryControl::find('20260602020000')->state()['status'])->toBe('running');
})->group('T-BAK-01');

test('T-BAK-01 while a recovery holds the application only sign-in, health and the Owner reading S-76 answer', function () {
    Recoveries::enterMaintenance('20260601020000');
    $this->get('/up')->assertOk();
    $this->get('/login')->assertOk();

    $this->actingAs($this->owner)->get('/dashboard')->assertStatus(503)->assertSee('Aplikasi sedang dipulihkan dari cadangan.');
    $json = $this->actingAs($this->owner)->getJson('/projects');
    $json->assertStatus(503)->assertJsonPath('error.code', 'MAINTENANCE')->assertHeader('Retry-After', '60');
    $this->actingAs($this->owner)->postJson('/settings/backups', ['client_uuid' => (string) Str::uuid()])->assertStatus(503)->assertJsonPath('error.code', 'MAINTENANCE');
    $this->actingAs($this->owner)->post('/logout')->assertRedirect();

    // The Owner still reads the page that shows the progress.
    $this->actingAs($this->owner)->get('/settings/backups')->assertOk()->assertInertia(fn ($page) => $page->where('maintenance', true));

    Recoveries::leaveMaintenance();
    $this->actingAs($this->owner)->get('/dashboard')->assertOk();
    $this->actingAs($this->owner)->get('/settings/backups')->assertOk()->assertInertia(fn ($page) => $page->where('maintenance', false));
})->group('T-BAK-01');

test('T-BAK-01 S-76 carries the key, the packages, the copy states and what is proven, and no secret', function () {
    $page = fn () => $this->actingAs($this->owner)->get('/settings/backups')->assertOk();
    $page()->assertInertia(fn ($p) => $p->component('settings/backups')->where('recipient', null)->where('packages', [])->where('running', null)
        ->where('offsite.configured', false)->where('externalCopy.state', 'none')->where('maintenance', false)
        ->where('health.level', 'attention')->where('health.label', 'Perlu perhatian')->where('health.reasons.0.key', 'backup_no_key')
        ->where('schedule', ['time' => '02:30', 'zone' => 'WIB'])->where('limits.chunkBytes', 8 * 1024 * 1024)->where('limits.downloadMinutes', 10)->where('limits.passwordMinutes', 5)
        ->where('passwordConfirmedUntil', null)->etc());

    $recipient = BackupFixtures::recipient();
    $package = BackupFixtures::package('daily', now()->subHours(3), 2048);
    BackupFixtures::package('pre_migration', now()->subHours(1), 1024);
    $this->withSession(['auth.password_confirmed_at' => time() - 60]);
    $response = $page();
    $response->assertInertia(fn ($p) => $p->where('recipient.fingerprint', $recipient->fingerprint)->has('packages', 2)
        ->where('packages.1.id', $package->id)->where('packages.1.kindLabel', 'Harian')->where('packages.1.copyState', 'none')->where('packages.1.filePresent', true)
        ->where('packages.0.kindLabel', 'Sebelum migrasi')->where('externalCopy.state', 'never')->where('health.level', 'healthy')
        ->where('passwordConfirmedUntil', fn ($until) => abs($until - (time() + 240) * 1000) < 5000)->etc());
    // Only the public recipient's fingerprint reaches the browser: neither the recipient string, a token hash nor a private key.
    expect($response->getContent())->not->toContain($recipient->recipient)->not->toContain('AGE-SECRET-KEY')->not->toContain('token_hash');

    // With an off-site remote configured the page says so; without one it says nothing is uploaded (T-OPS-03).
    config(['ops.offsite.remote' => 'latansa-bucket:cadangan']);
    $page()->assertInertia(fn ($p) => $p->where('offsite.configured', true));
})->group('T-BAK-01');
