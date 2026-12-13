<?php

use App\Backup\Age;
use App\Backup\Database;
use App\Backup\Manifest;
use App\Backup\ManifestSeal;
use App\Backup\PackageChecker;
use App\Backup\Pg;
use App\Backup\Proc;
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

/** A real custom-format dump of the world's database: reading lists it with `pg_restore` (docs/10 §8 step 5). */
function worldDump(): string
{
    // A unique name only: Proc creates the output file itself (mode 0600) and refuses one that exists.
    $out = tempnam(sys_get_temp_dir(), 'ljdump');
    unlink($out);
    $result = Proc::run([Pg::dumpBin(), '--format=custom', '--no-sync'], ['env' => Database::environment('backup'), 'stdout_file' => $out, 'timeout' => 120]);
    expect($result->ok())->toBeTrue();
    $dump = (string) file_get_contents($out);
    unlink($out);

    return $dump;
}

/**
 * A small package made by hand: the real manifest rules, sealed with this server's key unless `seal` is false, a real dump of
 * the world's database unless one is given, and the files given.
 *
 * @param  array<string, mixed>  $options  manifest (overrides), seal, entries (replaces the tar entries), dump, files, recipient
 */
function craft(array $options = []): string
{
    $dump = $options['dump'] ?? worldDump();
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
    if ($options['seal'] ?? true) {
        $manifest = ManifestSeal::sign($manifest);
    }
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
    // Hand-built manifests are sealed like the ones a backup makes, so the hash checks behind the seal are reached.
    $manifest = fn (array $files) => ManifestSeal::sign([
        'format' => 1, 'application' => 'latansajogja', 'kind' => 'manual', 'created_at' => ['utc' => '2026-12-01T00:00:00Z'], 'migrations' => Manifest::knownMigrations(),
        'postgres' => ['server' => '18'], 'row_counts' => [], 'numbering' => [], 'db' => ['path' => 'db.dump', 'size' => 4, 'sha256' => hash('sha256', $dump)], 'files' => $files,
    ]);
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

test('T-BAK-03 a manifest this server did not seal is refused: no seal, another server\'s key, a change after sealing', function () {
    $message = 'Cadangan ini tidak dibuat oleh server Latansa Jogja ini, atau APP_KEY server berbeda dari saat cadangan dibuat. Cadangan ditolak, tidak ada yang diubah. Bila server dipasang ulang, pasang APP_KEY dari salinan offline lalu coba lagi.';

    // Anyone holding the public recipient can encrypt a package: without the seal it is not read.
    $unsealed = readPackage(craft(['seal' => false]));
    expect($unsealed)->toBeInstanceOf(Refusal::class)->and($unsealed->code())->toBe('PACKAGE_UNVERIFIED')
        ->and($unsealed->userMessage())->toBe($message);
    nothingRestored();

    $forged = readPackage(craft(['seal' => false, 'manifest' => ['mac' => str_repeat('a', 64)]]));
    expect($forged->code())->toBe('PACKAGE_UNVERIFIED');
    nothingRestored();

    // Sealed under another APP_KEY: another server, or a reinstalled one without the offline APP_KEY.
    $ours = config('app.key');
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    $other = craft();
    config(['app.key' => $ours]);
    expect(readPackage($other)->code())->toBe('PACKAGE_UNVERIFIED');
    nothingRestored();

    // A sealed manifest changed afterwards (here the recorded hash of the dump, with a dump to match) no longer verifies.
    $dump = worldDump();
    $sealed = ManifestSeal::sign(['format' => 1, 'application' => 'latansajogja', 'kind' => 'manual', 'created_at' => ['utc' => '2026-12-01T00:00:00Z'],
        'migrations' => Manifest::knownMigrations(), 'row_counts' => [], 'numbering' => [], 'files' => [],
        'db' => ['path' => 'db.dump', 'size' => strlen($dump), 'sha256' => hash('sha256', $dump)]]);
    $swapped = $dump.'-';
    $changed = [...$sealed, 'db' => ['path' => 'db.dump', 'size' => strlen($swapped), 'sha256' => hash('sha256', $swapped)]];
    $tampered = readPackage(craft(['entries' => [['name' => 'manifest.json', 'content' => json_encode($changed)], ['name' => 'db.dump', 'content' => $swapped]]]));
    expect($tampered->code())->toBe('PACKAGE_UNVERIFIED');
    nothingRestored();
})->group('T-BAK-03');

test('T-BAK-03 a package sealed before the APP_KEY was rotated is read with APP_PREVIOUS_KEYS', function () {
    $old = 'base64:'.base64_encode(random_bytes(32));
    config(['app.key' => $old]);
    $file = craft();

    config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.previous_keys' => [$old]]);
    expect(readPackage($file))->toBeArray();
    Volume::removeTree($this->staging);

    config(['app.previous_keys' => []]);
    expect(readPackage($file)->code())->toBe('PACKAGE_UNVERIFIED');
    nothingRestored();
})->group('T-BAK-03');

test('T-BAK-03 a dump that pg_restore cannot list is refused as damaged, after the seal and the hashes passed', function () {
    $result = readPackage(craft(['dump' => 'not a dump at all']));
    expect($result)->toBeInstanceOf(Refusal::class)->and($result->code())->toBe('PACKAGE_CORRUPT');
    nothingRestored();
})->group('T-BAK-03');

test('T-BAK-03 a dump holding an object this application never creates is refused whole', function () {
    // A rule rewrites writes behind the application's back; the migrations never create one.
    DB::unprepared('create rule companies_shadow as on update to companies do also notify companies_changed');
    $result = readPackage(craft());
    DB::unprepared('drop rule companies_shadow on companies');

    expect($result)->toBeInstanceOf(Refusal::class)->and($result->code())->toBe('PACKAGE_UNSAFE')
        ->and($result->userMessage())->toContain('tidak aman')
        ->and($result->getMessage())->toContain('RULE public companies companies_shadow');
    nothingRestored();
})->group('T-BAK-03');

test('T-BAK-03 the restore list keeps only the allowed entries of the public schema and drops the grants', function () {
    $allowed = <<<'TOC'
;
; Archive created at 2026-12-01 00:00:00 UTC
;
6; 2615 2200 SCHEMA - public latansajogja_owner
3470; 0 0 ACL - SCHEMA public latansajogja_owner
2; 3079 16387 EXTENSION - pg_trgm 
3471; 0 0 COMMENT - EXTENSION pg_trgm 
252; 1255 16497 FUNCTION public guard() latansajogja_owner
217; 1259 16469 TABLE public companies latansajogja_owner
3472; 0 0 COMMENT public COLUMN companies.name latansajogja_owner
3474; 0 0 ACL public TABLE companies latansajogja_owner
216; 1259 16468 SEQUENCE public companies_id_seq latansajogja_owner
3475; 0 0 SEQUENCE OWNED BY public companies_id_seq latansajogja_owner
220; 1259 16493 VIEW public invoice_balances latansajogja_owner
3306; 2604 16472 DEFAULT public companies id latansajogja_owner
2097; 826 16615 DEFAULT ACL public DEFAULT PRIVILEGES FOR TABLES latansajogja_owner
3461; 0 16469 TABLE DATA public companies latansajogja_owner
3479; 0 0 SEQUENCE SET public companies_id_seq latansajogja_owner
3310; 2606 16476 CONSTRAINT public companies companies_pkey latansajogja_owner
3313; 1259 16492 INDEX public companies_name_trgm latansajogja_owner
3315; 2620 16498 TRIGGER public companies companies_guard latansajogja_owner
3314; 2606 16487 FK CONSTRAINT public projects projects_company_id_fkey latansajogja_owner
TOC;
    $kept = Pg::restoreList($allowed);
    expect($kept)->toHaveCount(16)
        ->and(array_filter($kept, fn (string $line) => str_contains($line, ' ACL ')))->toBe([])
        ->and($kept[0])->toStartWith('6; 2615 2200 SCHEMA - public');

    foreach ([
        '9; 2618 1 RULE public companies companies_shadow latansajogja_owner',
        '9; 3256 1 POLICY public companies p latansajogja_owner',
        '9; 3466 1 EVENT TRIGGER - et latansajogja_owner',
        '9; 6104 1 PUBLICATION - pub latansajogja_owner',
        '9; 6100 1 SUBSCRIPTION - sub latansajogja_owner',
        '9; 1417 1 SERVER - remote latansajogja_owner',
        '9; 1418 1 USER MAPPING - USER MAPPING latansajogja_owner SERVER remote latansajogja_owner',
        '9; 2613 1 BLOB - 16400 latansajogja_owner',
        '9; 1255 1 PROCEDURE public p() latansajogja_owner',
        '9; 1247 1 TYPE public t latansajogja_owner',
        '9; 2615 1 SCHEMA - evil latansajogja_owner',
        '9; 3079 1 EXTENSION - dblink ',
        '9; 0 0 COMMENT - EXTENSION dblink ',
        '9; 1259 1 TABLE evil companies latansajogja_owner',
        '9; 1255 1 FUNCTION pg_catalog now() latansajogja_owner',
        '9; 1259 1 MATERIALIZED VIEW public m latansajogja_owner',
        '9; 1259 1 INDEX ATTACH public i latansajogja_owner',
        'not a table of contents line',
    ] as $line) {
        expect(fn () => Pg::restoreList($allowed."\n".$line))->toThrow(Refusal::class);
    }
})->group('T-BAK-03');
