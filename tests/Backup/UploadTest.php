<?php

use App\Backup\Recoveries;
use App\Backup\Refusal;
use App\Backup\Uploads;
use App\Backup\Volume;
use Illuminate\Support\Str;
use Tests\Support\BackupWorld;

/*
| T-BAK-04 (step 1 of docs/10 §9): the owner uploads an external package in chunks of 8 MB, each with its SHA-256, into
| `incoming/`. A chunk that does not match its hash is refused and stored nowhere; a broken connection resumes with the same
| client_uuid and sends only what is missing; the joined file must have the declared size; the volume must hold twice the
| package. Nothing is read or restored until the owner's key has checked it.
*/

beforeEach(function () {
    $this->world = BackupWorld::start();
    $this->data = BackupWorld::seedBusiness($this);
    $this->world->recipient();
    config(['ops.backups.chunk_bytes' => 1000]);
    $this->body = random_bytes(3500);   // 4 chunks of 1000 bytes (the last 500)
});

afterEach(fn () => $this->world->stop());

function chunkOf(string $body, int $index): string
{
    return substr($body, $index * 1000, 1000);
}

test('T-BAK-04 the default chunk is 8 MB and an upload is split by it', function () {
    config(['ops.backups.chunk_bytes' => 8 * 1024 * 1024]);
    $meta = Uploads::create(1, 'cadangan.backup.age', 20 * 1024 * 1024, (string) Str::uuid());

    expect($meta['chunk_bytes'])->toBe(8_388_608)->and($meta['total_chunks'])->toBe(3)->and($meta['status'])->toBe('receiving')
        ->and($meta['received'])->toBe([]);
    Uploads::discard($meta['id']);
})->group('T-BAK-04');

test('T-BAK-04 every chunk is checked against its own hash; a wrong one is refused and kept nowhere', function () {
    $meta = Uploads::create(1, 'x.age', strlen($this->body), (string) Str::uuid());

    foreach ([
        'wrong hash' => [0, chunkOf($this->body, 0), hash('sha256', 'other')],
        'wrong size' => [1, substr(chunkOf($this->body, 1), 0, 999), hash('sha256', substr(chunkOf($this->body, 1), 0, 999))],
        'short last' => [3, chunkOf($this->body, 3).'x', hash('sha256', chunkOf($this->body, 3).'x')],
        'malformed hash' => [0, chunkOf($this->body, 0), 'not-a-hash'],
    ] as $label => [$index, $body, $hash]) {
        try {
            Uploads::storeChunk($meta, $index, $body, $hash);
            $this->fail("{$label} should be refused");
        } catch (Refusal $e) {
            expect($e->code())->toBe('PACKAGE_CORRUPT');
        }
    }
    foreach ([-1, 4, 99] as $index) {
        try {
            Uploads::storeChunk($meta, $index, 'x', hash('sha256', 'x'));
            $this->fail('an index outside the upload should be refused');
        } catch (Refusal $e) {
            expect($e->code())->toBe('PACKAGE_INVALID');
        }
    }
    expect(Uploads::received($meta['id']))->toBe([])->and(glob(Uploads::path($meta['id']).'/chunks/*'))->toBe([]);
})->group('T-BAK-04');

test('T-BAK-04 a broken upload resumes with the same client_uuid and sends only what is missing, in any order', function () {
    $uuid = (string) Str::uuid();
    $meta = Uploads::create(1, 'x.age', strlen($this->body), $uuid);
    foreach ([2, 0] as $index) {
        Uploads::storeChunk($meta, $index, chunkOf($this->body, $index), hash('sha256', chunkOf($this->body, $index)));
    }
    // The page reloads: the same request returns the same upload and what it has already.
    $again = Uploads::create(1, 'x.age', strlen($this->body), $uuid);
    expect($again['id'])->toBe($meta['id'])->and($again['received'])->toBe([0, 2])->and(count(glob(Volume::incoming().'/[0-9]*')))->toBe(1);

    // An identical resend is accepted; the missing ones complete it.
    Uploads::storeChunk($again, 2, chunkOf($this->body, 2), hash('sha256', chunkOf($this->body, 2)));
    foreach ([3, 1] as $index) {
        Uploads::storeChunk($again, $index, chunkOf($this->body, $index), hash('sha256', chunkOf($this->body, $index)));
    }
    $done = Uploads::complete(Uploads::find($meta['id']));

    expect($done['status'])->toBe('complete')->and($done['sha256'])->toBe(hash('sha256', $this->body))
        ->and(file_get_contents(Uploads::path($meta['id']).'/package.age'))->toBe($this->body)
        ->and(substr(sprintf('%o', fileperms(Uploads::path($meta['id']).'/package.age')), -4))->toBe('0600')
        ->and(glob(Uploads::path($meta['id']).'/chunks/*'))->toBe([]);
    // Another owner's request with another client_uuid is another upload.
    expect(Uploads::create(1, 'x.age', strlen($this->body), (string) Str::uuid())['id'])->not->toBe($meta['id']);
})->group('T-BAK-04');

test('T-BAK-04 an upload with a chunk missing is not completed', function () {
    $meta = Uploads::create(1, 'x.age', strlen($this->body), (string) Str::uuid());
    foreach ([0, 1, 3] as $index) {
        Uploads::storeChunk($meta, $index, chunkOf($this->body, $index), hash('sha256', chunkOf($this->body, $index)));
    }

    expect(fn () => Uploads::complete(Uploads::find($meta['id'])))->toThrow(Refusal::class);
    expect(is_file(Uploads::path($meta['id']).'/package.age'))->toBeFalse();
})->group('T-BAK-04');

test('T-BAK-04 the volume must hold twice the package before an upload starts, and says how much is needed', function () {
    Volume::fake(free: 5000);

    try {
        Uploads::create(1, 'x.age', 4000, (string) Str::uuid());
        $this->fail('expected DISK_SPACE');
    } catch (Refusal $e) {
        expect($e->code())->toBe('DISK_SPACE')->and($e->replacements())->toHaveKeys(['perlu', 'tersedia']);
    }
    Volume::fake(null);
    expect(glob(Volume::incoming().'/[0-9]*'))->toBe([]);
})->group('T-BAK-04');

test('T-BAK-04 the file name is a display name only, and old uploads that no recovery uses are removed', function () {
    $meta = Uploads::create(1, '../../etc/passwd; rm -rf', 3000, (string) Str::uuid());
    expect($meta['file_name'])->toBe('passwd_ rm -rf')->and(Uploads::path($meta['id']))->toStartWith(Volume::incoming().'/');

    // A path-shaped id never reaches the filesystem.
    expect(Uploads::find('../x'))->toBeNull()->and(Uploads::find('12ab'))->toBeNull();
    Uploads::discard('../../x');
    expect(is_dir(Volume::incoming()))->toBeTrue();

    $old = Uploads::find($meta['id']);
    $old['created_at'] = gmdate('c', time() - 49 * 3600);
    Uploads::save($old);
    Uploads::expireOld();
    expect(Uploads::find($meta['id']))->toBeNull()->and(Recoveries::open())->toBe([]);
})->group('T-BAK-04');
