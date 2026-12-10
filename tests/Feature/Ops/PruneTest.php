<?php

use App\Models\Company;
use App\Models\Product;
use App\Models\Project;
use App\Ops\OperationsLock;
use App\Ops\RecoveryState;
use App\Support\ProductPhotos;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
| T-OPS-03 (the prune part; the off-site copy with rclone arrives with the backup module, S20) `app:prune` (docs/02 §13,
| docs/10 §5): removes the preview cache older than 7 days, tmp/ older than 1 day, leftover *.pdf.part files, expired
| sessions and files no row refers to once they are older than 24 hours; never a file the database refers to, never a final
| PDF, a company image or the numbering guard; suspended while a recovery is open; holds the operations lock; records
| its result in system_runs.
*/

afterEach(function () {
    (new ReflectionProperty(OperationsLock::class, 'heldBy'))->setValue(null, null);
    DB::select('select pg_advisory_unlock_all()');
});

/** Puts a file on the fake private disk with the given age in hours. */
function opsPruneFile(string $path, int $ageHours = 0, string $content = 'x'): string
{
    Storage::disk('local')->put($path, $content);
    touch(Storage::disk('local')->path($path), time() - $ageHours * 3600);

    return $path;
}

function opsPruneExists(string $path): bool
{
    return Storage::disk('local')->exists($path);
}

test('T-OPS-03 the preview cache is kept for 7 days, tmp/ and leftover PDF parts for 1 day', function () {
    Storage::fake('local');
    $oldCache = opsPruneFile('preview-cache/old.pdf', 24 * 8);
    $newCache = opsPruneFile('preview-cache/new.pdf', 24 * 6);
    $oldTmp = opsPruneFile('tmp/import/old.csv', 25);
    $newTmp = opsPruneFile('tmp/import/new.csv', 23);
    $oldPart = opsPruneFile('documents/2026/old.pdf.part', 25);
    $newPart = opsPruneFile('documents/2026/new.pdf.part', 1);
    $finalPdf = opsPruneFile('documents/2026/final.pdf', 24 * 400, '%PDF-final');

    $this->artisan('app:prune')->assertSuccessful();

    expect(opsPruneExists($oldCache))->toBeFalse()->and(opsPruneExists($newCache))->toBeTrue()
        ->and(opsPruneExists($oldTmp))->toBeFalse()->and(opsPruneExists($newTmp))->toBeTrue()
        ->and(opsPruneExists($oldPart))->toBeFalse()->and(opsPruneExists($newPart))->toBeTrue()
        ->and(opsPruneExists($finalPdf))->toBeTrue();
})->group('T-OPS-03');

test('T-OPS-03 a file a database row refers to is never removed, however old; unreferenced files go after the grace period', function () {
    Storage::fake('local');
    $company = Company::factory()->create();
    $project = Project::factory()->for($company)->create();
    $product = Product::factory()->create();

    // Referenced: the product photo (both files), a project upload, a company upload.
    $sha = str_repeat('a', 64);
    DB::table('products')->where('id', $product->id)->update(['photo_sha256' => $sha]);
    $photo = opsPruneFile(ProductPhotos::path($sha, 'full'), 24 * 400);
    $thumb = opsPruneFile(ProductPhotos::path($sha, 'thumb'), 24 * 400);
    $uploadPath = opsPruneFile("projects/{$project->id}/files/referenced.pdf", 24 * 400);
    $companyUpload = opsPruneFile("companies/{$company->id}/files/referenced.pdf", 24 * 400);
    foreach ([[$uploadPath, $project->id, 'lainnya'], [$companyUpload, null, 'npwp']] as [$path, $projectId, $kind]) {
        DB::table('attachments')->insert(['company_id' => $company->id, 'project_id' => $projectId, 'kind' => $kind, 'original_name' => 'berkas.pdf',
            'path' => $path, 'mime' => 'application/pdf', 'size_bytes' => 1, 'sha256' => str_repeat('b', 64)]);
    }
    // Never touched by prune: final PDFs, company images (documents pin them by hash) and the numbering guard.
    $kept = [
        opsPruneFile('documents/2026/final.pdf', 24 * 400),
        opsPruneFile("companies/{$company->id}/images/".str_repeat('c', 64).'.png', 24 * 400),
        opsPruneFile('numbering/last-issued', 24 * 400, '12'),
    ];
    // Unreferenced: an old photo of a replaced product photo and uploads whose rows are gone; one of them still fresh.
    $orphanSha = str_repeat('d', 64);
    $orphans = [
        opsPruneFile(ProductPhotos::path($orphanSha, 'full'), 30),
        opsPruneFile(ProductPhotos::path($orphanSha, 'thumb'), 30),
        opsPruneFile("projects/{$project->id}/files/orphan.pdf", 48),
        opsPruneFile("companies/{$company->id}/files/orphan.pdf", 48),
    ];
    $fresh = opsPruneFile("projects/{$project->id}/files/just-uploaded.pdf", 1);

    // With the default 24-hour grace period only the old orphans go.
    $this->artisan('app:prune')->assertSuccessful();
    foreach ($orphans as $path) {
        expect(opsPruneExists($path))->toBeFalse($path);
    }
    foreach ([$photo, $thumb, $uploadPath, $companyUpload, $fresh, ...$kept] as $path) {
        expect(opsPruneExists($path))->toBeTrue($path);
    }

    // Even with no grace period at all the referenced files and the protected folders stay; the fresh orphan goes.
    $this->artisan('app:prune', ['--grace' => 0])->assertSuccessful();
    expect(opsPruneExists($fresh))->toBeFalse();
    foreach ([$photo, $thumb, $uploadPath, $companyUpload, ...$kept] as $path) {
        expect(opsPruneExists($path))->toBeTrue($path);
    }
})->group('T-OPS-03');

test('T-OPS-03 expired sessions go, live ones stay', function () {
    Storage::fake('local');
    config(['session.driver' => 'database', 'session.lifetime' => 120]);
    DB::table('sessions')->insert([
        ['id' => 'expired', 'payload' => 'x', 'last_activity' => now()->subMinutes(121)->getTimestamp()],
        ['id' => 'live', 'payload' => 'x', 'last_activity' => now()->subMinutes(5)->getTimestamp()],
    ]);

    $this->artisan('app:prune')->assertSuccessful();

    expect(DB::table('sessions')->pluck('id')->all())->toBe(['live']);
})->group('T-OPS-03');

test('T-OPS-03 a run is recorded in system_runs under the operations lock; --dry-run changes and records nothing', function () {
    Storage::fake('local');
    $old = opsPruneFile('preview-cache/old.pdf', 24 * 8);

    $this->artisan('app:prune', ['--dry-run' => true])->expectsOutputToContain('Would remove 1 preview cache')->assertSuccessful();
    expect(opsPruneExists($old))->toBeTrue()->and(DB::table('system_runs')->count())->toBe(0)->and(DB::table('ops_requests')->count())->toBe(0);

    $this->artisan('app:prune')->expectsOutputToContain('Removed 1 preview cache')->assertSuccessful();
    $run = DB::table('system_runs')->where('task', 'prune')->sole();
    $request = DB::table('ops_requests')->sole();
    expect($run->ok)->toBeTrue()->and($run->finished_at)->not->toBeNull()->and($run->message)->toContain('Removed 1 preview cache')
        ->and($request->kind)->toBe('prune')->and($request->status)->toBe('done');
})->group('T-OPS-03');

test('T-OPS-03 while a recovery is open nothing is removed and the run says it was skipped', function () {
    Storage::fake('local');
    $old = opsPruneFile('preview-cache/old.pdf', 24 * 8);
    $orphan = opsPruneFile('projects/1/files/orphan.pdf', 48);
    app()->instance(RecoveryState::class, new class implements RecoveryState
    {
        public function isOpen(): bool
        {
            return true;
        }
    });

    $this->artisan('app:prune', ['--grace' => 0])->expectsOutputToContain('A recovery is open')->assertSuccessful();

    expect(opsPruneExists($old))->toBeTrue()->and(opsPruneExists($orphan))->toBeTrue();
    $run = DB::table('system_runs')->where('task', 'prune')->sole();
    expect($run->ok)->toBeTrue()->and($run->message)->toBe('Skipped: a recovery is open.')->and(DB::table('ops_requests')->count())->toBe(0);
})->group('T-OPS-03');

test('T-OPS-03 while another operation holds the lock prune is deferred, not failed, and removes nothing', function () {
    Storage::fake('local');
    $old = opsPruneFile('preview-cache/old.pdf', 24 * 8);
    $other = fopen(config('ops.lock_file'), 'c');
    flock($other, LOCK_EX | LOCK_NB);

    try {
        $this->artisan('app:prune')->expectsOutputToContain('Pruning is deferred')->assertSuccessful();
    } finally {
        flock($other, LOCK_UN);
        fclose($other);
    }

    expect(opsPruneExists($old))->toBeTrue();
    expect(DB::table('system_runs')->where('task', 'prune')->sole()->message)->toBe('Skipped: another operation holds the lock.');
})->group('T-OPS-03');

test('T-OPS-03 app:prune is scheduled nightly at 04:00 WIB and only runs in the ops container', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'app:prune'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('0 4 * * *')->and($event->timezone)->toBe('Asia/Jakarta');

    config(['ops.container' => false]);
    expect($event->filtersPass(app()))->toBeFalse();
    config(['ops.container' => true]);
    expect($event->filtersPass(app()))->toBeTrue();
})->group('T-OPS-03');
