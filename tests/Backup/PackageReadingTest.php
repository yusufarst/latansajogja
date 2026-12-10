<?php

use App\Backup\Age;
use App\Backup\Manifest;
use App\Backup\PackageChecker;
use App\Backup\Refusal;
use App\Backup\Volume;
use Illuminate\Support\Facades\DB;
use Tests\Support\BackupWorld;
use Tests\Support\RawTar;

/*
| T-BAK-03: a tampered byte, a truncated file, the wrong key, another application's package (Kasir Latansa), a newer format
| or a newer schema, a path with `..`, an absolute path, a link and an archive bomb are each refused before anything is
| restored, with an Indonesian message. The order is that of docs/10 §8: age authentication, tar safety, manifest, hashes.
*/

beforeEach(function () {
    $this->world = BackupWorld::start();
    $this->data = BackupWorld::seedBusiness($this);
    $this->recipient = $this->world->recipient();
    $this->counts = BackupWorld::counts();
    $this->staging = Volume::incoming().'/1/staging';
});

afterEach(fn () => $this->world->stop());

/**
 * A small package made by hand: the real manifest rules, a fake dump (nothing here restores it) and the files given.
 *
 * @param  array<string, mixed>  $options  manifest (overrides), entries (replaces the tar entries), dump, files, recipient
 */
function craft(array $options = []): string
{
    $dump = $options['dump'] ?? 'not a real dump, reading never restores it';
    $files = $options['files'] ?? ['numbering/last-issued' => '5'];
    $manifest = [
        'format' => 1, 'application' => 'latansajogja', 'kind' => 'manual',
        'created_at' => ['utc' => '2026-12-01T00:00:00Z', 'wib' => '2026-12-01T07:00:00+07:00'],
        'release' => 'test-sha', 'image_digest' => null, 'last_migration' => 'x', 'migrations' => Manifest::knownMigrations(),
        'postgres' => ['server' => '18.0', 'dump' => 'pg_dump (PostgreSQL) 18.0'], 'database' => ['encoding' => 'UTF8'],
        'row_counts' => ['companies' => 1], 'excluded_data' => ['sessions'],
        'numbering' => ['document_number_seq' => 5, 'product_code_seq' => 3, 'register_max' => 5, 'guard' => 5],
        'db' => ['path' => 'db.dump', 'size' => strlen($dump), 'sha256' => hash('sha256', $dump)],
        'files' => array_map(fn ($path, $content) => ['path' => 'files/'.$path, 'size' => strlen($content), 'sha256' => hash('sha256', $content)], array_keys($files), $files),
        ...($options['manifest'] ?? []),
    ];
    $entries = $options['entries'] ?? [
        ['name' => 'manifest.json', 'content' => json_encode($manifest)],
        ['name' => 'db.dump', 'content' => $dump],
        ...array_map(fn ($path, $content) => ['name' => 'files/'.$path, 'content' => $content], array_keys($files), $files),
    ];
    $tar = tempnam(sys_get_temp_dir(), 'ljtar');
    file_put_contents($tar, RawTar::build($entries));
    $out = tempnam(sys_get_temp_dir(), 'ljage');
    unlink($out);
    Age::encrypt($options['recipient'] ?? test()->world->key['recipient'], $tar, $out, 60);
    unlink($tar);

    return $out;
}

/** Reads a package with the world's key (or the one given) and returns what the checker threw, or the summary. */
function readPackage(string $file, ?string $secret = null): array|Refusal
{
    try {
        return (new PackageChecker)->check($file, $secret ?? test()->world->key['secret'], test()->staging);
    } catch (Refusal $e) {
        return $e;
    }
}

/** Nothing was restored: no staging, the same rows, no recovery, no live file touched. */
function nothingRestored(): void
{
    expect(is_dir(test()->staging))->toBeFalse()
        ->and(BackupWorld::counts())->toBe(test()->counts)
        ->and(glob(Volume::recovery().'/*'))->toBe([])
        ->and(DB::table('ops_requests')->count())->toBe(0);
}

test('T-BAK-03 a package that is intact and ours is read, with its summary', function () {
    $file = craft();
    $summary = readPackage($file);

    expect($summary)->toBeArray()->and($summary['counts']['companies'])->toBe(1)->and($summary['created_at']['utc'])->toBe('2026-12-01T00:00:00Z')
        ->and($summary['older_schema'])->toBeFalse()->and($summary['capacity_ok'])->toBeTrue();
    expect(file_get_contents($this->staging.'/files/numbering/last-issued'))->toBe('5')
        ->and(substr(sprintf('%o', fileperms($this->staging.'/db.dump')), -4))->toBe('0600');
})->group('T-BAK-03');

test('T-BAK-03 a tampered byte and a truncated file are refused as damaged', function () {
    $file = craft(['files' => ['numbering/last-issued' => str_repeat('x', 200_000)]]);
    $bytes = (string) file_get_contents($file);

    $tampered = $bytes;
    $tampered[(int) (strlen($bytes) * 0.6)] = chr(ord($tampered[(int) (strlen($bytes) * 0.6)]) ^ 1);
    file_put_contents($file.'.t', $tampered);
    $result = readPackage($file.'.t');
    expect($result)->toBeInstanceOf(Refusal::class)->and($result->code())->toBe('PACKAGE_CORRUPT')
        ->and($result->userMessage())->toBe('File cadangan rusak atau terpotong. Salin ulang dari penyimpanan eksternal.');
    nothingRestored();

    foreach ([100, 5000, (int) (strlen($bytes) / 2)] as $cut) {
        file_put_contents($file.'.c', substr($bytes, 0, strlen($bytes) - $cut));
        $result = readPackage($file.'.c');
        expect($result)->toBeInstanceOf(Refusal::class)->and($result->code())->toBe('PACKAGE_CORRUPT');
        nothingRestored();
    }
    // A header that was cut off or damaged is a damaged file too.
    file_put_contents($file.'.c', substr($bytes, 0, 60));
    expect(readPackage($file.'.c')->code())->toBe('PACKAGE_CORRUPT');
    nothingRestored();
})->group('T-BAK-03');

test('T-BAK-03 the wrong key and a file that is not age are refused with their own messages', function () {
    $file = craft();
    $stranger = BackupWorld::newKey();

    $wrong = readPackage($file, $stranger['secret']);
    expect($wrong)->toBeInstanceOf(Refusal::class)->and($wrong->code())->toBe('PACKAGE_WRONG_KEY')
        ->and($wrong->userMessage())->toContain('Kunci pemulihan ini tidak cocok');
    nothingRestored();

    file_put_contents($file.'.txt', "this is a text file, not an age file\n");
    $text = readPackage($file.'.txt');
    expect($text->code())->toBe('PACKAGE_NOT_AGE')->and($text->userMessage())->toContain('bukan cadangan terenkripsi');
    nothingRestored();
})->group('T-BAK-03');

test('T-BAK-03 the key is used in memory only: never in a file, the log or the error', function () {
    $secret = $this->world->key['secret'];
    $result = readPackage(craft(), BackupWorld::newKey()['secret']);
    expect($result)->toBeInstanceOf(Refusal::class)
        ->and($result->getMessage().$result->userMessage())->not->toContain('AGE-SECRET-KEY');
    // No file under the backups volume, the system temp folder of this run or the logs holds the key.
    $found = shell_exec('grep -rl '.escapeshellarg($secret).' '.escapeshellarg($this->world->backups).' '.escapeshellarg(storage_path('logs')).' 2>/dev/null') ?: '';
    expect(trim($found))->toBe('');
    expect(Age::extractIdentity("# created: x\n# public key: age1xyz\n".$secret."\n"))->toBe($secret)
        ->and(Age::extractIdentity('AGE-PLUGIN-YUBIKEY-1ABCDEF'))->toBeNull()
        ->and(Age::extractIdentity('hello'))->toBeNull();
})->group('T-BAK-03');

test('T-BAK-03 another application\'s package, a newer format and a newer schema are refused', function () {
    $foreign = readPackage(craft(['manifest' => ['application' => 'kasir-latansa']]));
    expect($foreign)->toBeInstanceOf(Refusal::class)->and($foreign->code())->toBe('PACKAGE_FOREIGN')
        ->and($foreign->userMessage())->toBe('Cadangan ini bukan milik Latansa Jogja (aplikasi: kasir-latansa). Cadangan ditolak, tidak ada yang diubah.');
    nothingRestored();

    $newerFormat = readPackage(craft(['manifest' => ['format' => 2]]));
    expect($newerFormat->code())->toBe('PACKAGE_NEWER_FORMAT')->and($newerFormat->userMessage())->toContain('lebih baru');
    nothingRestored();

    $newerSchema = readPackage(craft(['manifest' => ['migrations' => [...Manifest::knownMigrations(), '2099_01_01_000001_a_future_migration']]]));
    expect($newerSchema->code())->toBe('PACKAGE_NEWER_SCHEMA')->and($newerSchema->userMessage())->toContain('versi aplikasi yang lebih baru');
    nothingRestored();

    // An older schema is allowed: it restores into an older schema, and the summary says so.
    $older = readPackage(craft(['manifest' => ['migrations' => array_slice(Manifest::knownMigrations(), 0, 3)]]));
    expect($older)->toBeArray()->and($older['older_schema'])->toBeTrue();
})->group('T-BAK-03');

test('T-BAK-03 a path with .., an absolute path, a link and other unsafe entries are refused', function (array $entry) {
    $manifest = ['files' => []];
    $file = craft(['manifest' => $manifest, 'entries' => [
        ['name' => 'manifest.json', 'content' => json_encode(['x' => 1])],
        $entry,
    ]]);
    $result = readPackage($file);
    expect($result)->toBeInstanceOf(Refusal::class)->and($result->code())->toBe('PACKAGE_UNSAFE')
        ->and($result->userMessage())->toContain('tidak aman');
    nothingRestored();
})->with([
    'dot dot' => [['name' => 'files/../../etc/cron.d/x', 'content' => 'x']],
    'absolute' => [['name' => '/etc/passwd', 'content' => 'x']],
    'backslash' => [['name' => 'files\\evil', 'content' => 'x']],
    'symlink' => [['name' => 'files/link', 'type' => '2']],
    'hard link' => [['name' => 'files/link', 'type' => '1']],
    'directory' => [['name' => 'files/dir/', 'type' => '5']],
    'device' => [['name' => 'files/dev', 'type' => '3']],
    'extended header' => [['name' => 'files/x', 'type' => 'x', 'content' => '']],
    'control character' => [['name' => "files/a\x01b", 'content' => 'x']],
    'inner dot dot' => [['name' => 'files/a/../b', 'content' => 'x']],
])->group('T-BAK-03');

test('T-BAK-03 an unsafe entry is refused before the manifest is judged', function () {
    // A foreign manifest first, an unsafe entry second: tar safety (step 2) outranks the manifest (step 3).
    $foreign = ['application' => 'kasir-latansa'];
    $file = craft(['manifest' => $foreign, 'entries' => [
        ['name' => 'manifest.json', 'content' => json_encode(['application' => 'kasir-latansa'])],
        ['name' => '../escape', 'content' => 'x'],
    ]]);
    expect(readPackage($file)->code())->toBe('PACKAGE_UNSAFE');
    nothingRestored();

    // And authentication (step 1) outranks both: the same package with one flipped byte is damaged, not unsafe.
    $bytes = (string) file_get_contents($file);
    $bytes[strlen($bytes) - 30] = chr(ord($bytes[strlen($bytes) - 30]) ^ 1);
    file_put_contents($file.'.t', $bytes);
    expect(readPackage($file.'.t')->code())->toBe('PACKAGE_CORRUPT');
})->group('T-BAK-03');

test('T-BAK-03 an archive bomb is refused: too many entries, a size beyond 4 times the package, more than the disk holds', function () {
    config(['ops.backups.max_entries' => 5]);
    $entries = [['name' => 'manifest.json', 'content' => '{}']];
    foreach (range(1, 8) as $i) {
        $entries[] = ['name' => "files/f{$i}", 'content' => 'x'];
    }
    $many = readPackage(craft(['entries' => $entries]));
    expect($many->code())->toBe('PACKAGE_UNSAFE');
    nothingRestored();

    config(['ops.backups.max_entries' => 200_000]);
    // An entry that declares 10 GB while the whole package is a few hundred bytes: refused from its header, before a byte is read.
    $bomb = readPackage(craft(['entries' => [['name' => 'manifest.json', 'content' => '{}'], ['name' => 'files/bomb', 'size' => 10 * 1024 ** 3, 'content' => '']]]));
    expect($bomb->code())->toBe('PACKAGE_TOO_LARGE')->and($bomb->userMessage())->toContain('terlalu besar');
    nothingRestored();

    // Within 4 times the package, but more than the free space: refused with the space needed.
    $file = craft(['files' => ['numbering/last-issued' => str_repeat('a', 100_000)]]);
    Volume::fake(free: 50_000);
    $space = readPackage($file);
    expect($space->code())->toBe('DISK_SPACE')->and($space->userMessage())->toContain('Ruang disk tidak cukup: perlu');
    Volume::fake(null);
    nothingRestored();
})->group('T-BAK-03');

test('T-BAK-03 a file that does not match its hash, a missing file and an unlisted file are refused', function () {
    $dump = 'dump';
    $manifest = fn (array $files) => [
        'format' => 1, 'application' => 'latansajogja', 'kind' => 'manual', 'created_at' => ['utc' => '2026-12-01T00:00:00Z'], 'migrations' => Manifest::knownMigrations(),
        'postgres' => ['server' => '18'], 'row_counts' => [], 'numbering' => [], 'db' => ['path' => 'db.dump', 'size' => 4, 'sha256' => hash('sha256', $dump)], 'files' => $files,
    ];
    $listed = [['path' => 'files/a', 'size' => 3, 'sha256' => hash('sha256', 'abc')]];

    $wrongContent = readPackage(craft(['entries' => [['name' => 'manifest.json', 'content' => json_encode($manifest($listed))], ['name' => 'db.dump', 'content' => $dump], ['name' => 'files/a', 'content' => 'abd']]]));
    expect($wrongContent->code())->toBe('PACKAGE_HASH_MISMATCH')->and($wrongContent->userMessage())->toContain('files/a');
    nothingRestored();

    $missing = readPackage(craft(['entries' => [['name' => 'manifest.json', 'content' => json_encode($manifest($listed))], ['name' => 'db.dump', 'content' => $dump]]]));
    expect($missing->code())->toBe('PACKAGE_INVALID');
    nothingRestored();

    $unlisted = readPackage(craft(['entries' => [['name' => 'manifest.json', 'content' => json_encode($manifest([]))], ['name' => 'db.dump', 'content' => $dump], ['name' => 'files/extra', 'content' => 'x']]]));
    expect($unlisted->code())->toBe('PACKAGE_INVALID');
    nothingRestored();

    $noManifestFirst = readPackage(craft(['entries' => [['name' => 'db.dump', 'content' => $dump]]]));
    expect($noManifestFirst->code())->toBe('PACKAGE_INVALID');
    nothingRestored();

    $twice = readPackage(craft(['entries' => [['name' => 'manifest.json', 'content' => json_encode($manifest([]))], ['name' => 'db.dump', 'content' => $dump], ['name' => 'db.dump', 'content' => $dump]]]));
    expect($twice->code())->toBe('PACKAGE_UNSAFE');
    nothingRestored();
})->group('T-BAK-03');

test('T-BAK-03 a package that has no end marker or trailing data is refused', function () {
    $tar = RawTar::build([['name' => 'manifest.json', 'content' => '{}']], end: false);
    $file = tempnam(sys_get_temp_dir(), 'ljage');
    file_put_contents($file.'.tar', $tar);
    @unlink($file);
    Age::encrypt($this->world->key['recipient'], $file.'.tar', $file, 60);
    expect(readPackage($file)->code())->toBe('PACKAGE_CORRUPT');

    file_put_contents($file.'.tar', RawTar::build([['name' => 'manifest.json', 'content' => '{}']]).'GARBAGE AFTER THE END');
    @unlink($file);
    Age::encrypt($this->world->key['recipient'], $file.'.tar', $file, 60);
    expect(readPackage($file)->code())->toBe('PACKAGE_UNSAFE');
    nothingRestored();
})->group('T-BAK-03');
