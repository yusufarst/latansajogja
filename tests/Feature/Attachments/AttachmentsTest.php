<?php

use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
 * T-ATT-01 project uploads (A-DOC-14…A-DOC-16, BR-39, BR-98): typed by content, abuse refused or neutralised, images
 * re-encoded without metadata, random names on the private disk, scoped and safely served. The browser-side shrink of
 * a large photo is covered by the E2E test of the same ID.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->company = Company::factory()->create(['code' => 'C001']);
    $this->project = Project::factory()->for($this->company)->withItems([['Kertas A4', '10', 58_000]])->create();
    $this->owner = User::factory()->owner()->create();
    $this->actingAs($this->owner);
});

function uploadTo(Project $project, UploadedFile $file, string $kind = 'lainnya', array $extra = []): TestResponse
{
    return test()->post("/projects/{$project->id}/attachments", ['kind' => $kind, 'file' => $file, ...$extra]);
}

/** A small JPEG with an APP1 Exif segment holding (synthetic) location text right after the start marker. */
function jpegWithLocation(): string
{
    $image = imagecreatetruecolor(40, 30);
    imagefilledrectangle($image, 0, 0, 39, 29, imagecolorallocate($image, 30, 90, 160));
    ob_start();
    imagejpeg($image, null, 90);
    $jpeg = (string) ob_get_clean();
    $payload = "Exif\0\0GPSLatitude=-7.79-sintetis GPSLongitude=110.36-sintetis";
    $segment = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

    return substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
}

/** A PNG header that claims the given size, with no pixel data: enough for the pixel limit check. */
function pngHeader(int $width, int $height): string
{
    $ihdr = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);
    $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

    return "\x89PNG\r\n\x1a\n".$chunk('IHDR', $ihdr).$chunk('IEND', '');
}

function pngBytes(): string
{
    $image = imagecreatetruecolor(20, 20);
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

test('a PDF is stored as received under a random name on the private disk, with its kind, reference and activity', function () {
    $bytes = "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n";
    uploadTo($this->project, UploadedFile::fake()->createWithContent('SPK klien.pdf', $bytes), 'pesanan_klien', [
        'reference_number' => 'SPK-001/CONTOH/2026', 'reference_date' => '2026-06-08',
    ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('inertia.flash_data.toast.message', 'SPK klien.pdf diunggah.');

    $attachment = Attachment::query()->sole();
    expect($attachment->project_id)->toBe($this->project->id)->and($attachment->company_id)->toBe($this->company->id)
        ->and($attachment->kind)->toBe('pesanan_klien')->and($attachment->mime)->toBe('application/pdf')
        ->and($attachment->original_name)->toBe('SPK klien.pdf')
        ->and($attachment->reference_number)->toBe('SPK-001/CONTOH/2026')
        ->and($attachment->reference_date->toDateString())->toBe('2026-06-08')
        ->and($attachment->sha256)->toBe(hash('sha256', $bytes))
        ->and($attachment->path)->toStartWith("projects/{$this->project->id}/files/")->toEndWith('.pdf')
        ->and($attachment->path)->not->toContain('SPK');
    expect(Storage::disk('local')->get($attachment->path))->toBe($bytes);
    expect(ActivityLog::query()->where('action', 'A-DOC-14')->where('subject_id', $attachment->id)->value('changes'))
        ->toMatchArray(['sha256' => [null, hash('sha256', $bytes)]]);

    // From a dialog the answer is JSON, so the file is attached without leaving it.
    $this->postJson("/projects/{$this->project->id}/attachments", ['kind' => 'hps', 'file' => UploadedFile::fake()->createWithContent('hps.pdf', $bytes)])
        ->assertCreated()->assertJsonPath('attachment.kind_label', 'HPS')->assertJsonPath('message', 'hps.pdf diunggah.');
})->group('T-ATT-01');

test('images are re-encoded without location metadata; an appended payload is dropped', function () {
    uploadTo($this->project, UploadedFile::fake()->createWithContent('foto serah terima.jpg', jpegWithLocation()), 'foto_serah_terima')
        ->assertSessionHasNoErrors();
    $photo = Attachment::query()->sole();
    $stored = Storage::disk('local')->get($photo->path);
    expect($photo->mime)->toBe('image/jpeg')->and($stored)->not->toContain('GPSLatitude')->not->toContain('Exif')
        ->and(getimagesizefromstring($stored)[0])->toBe(40);

    // A PNG with PHP appended (a polyglot) is accepted as an image and stored without the payload.
    uploadTo($this->project, UploadedFile::fake()->createWithContent('gambar.png', pngBytes().'<?php echo "x"; ?>'))->assertSessionHasNoErrors();
    $png = Attachment::query()->latest('id')->first();
    expect(Storage::disk('local')->get($png->path))->not->toContain('<?php')->and($png->path)->toEndWith('.png');

    // A real JPEG named with a double extension is typed by content: stored as .jpg, and the label ends in .jpg too (NEW-05).
    uploadTo($this->project, UploadedFile::fake()->createWithContent('bukti.jpg.php', jpegWithLocation()), 'bukti_transfer')->assertSessionHasNoErrors();
    $double = Attachment::query()->latest('id')->first();
    expect($double->path)->toEndWith('.jpg')->and($double->mime)->toBe('image/jpeg')->and($double->original_name)->toBe('bukti.jpg.jpg');
})->group('T-ATT-01');

test('wrong content, SVG, HTML, PHP, oversize and more than 24 megapixels are refused and nothing is stored', function () {
    $refused = 'File tidak didukung atau lebih dari 10 MB.';
    $cases = [
        'teks.pdf' => 'bukan pdf, hanya teks biasa',
        'gambar.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
        'gambar.png' => '<svg xmlns="http://www.w3.org/2000/svg"></svg>',
        'halaman.html' => '<!doctype html><html><body>contoh</body></html>',
        'skrip.pdf.php' => '<?php echo "contoh"; ?>',
        'besar.png' => pngHeader(6000, 4100),
    ];
    foreach ($cases as $name => $content) {
        uploadTo($this->project, UploadedFile::fake()->createWithContent($name, $content))->assertSessionHasErrors(['file' => $refused]);
    }
    uploadTo($this->project, UploadedFile::fake()->create('besar.pdf', 10 * 1024 + 1, 'application/pdf'))->assertSessionHasErrors('file');
    uploadTo($this->project, UploadedFile::fake()->createWithContent('x.pdf', '%PDF-1.4'), 'npwp')->assertSessionHasErrors('kind');

    expect(Attachment::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
})->group('T-ATT-01');

test('viewing is scope-checked and served with nosniff, a sandbox policy and no caching', function () {
    $bytes = "%PDF-1.4\n%%EOF\n";
    uploadTo($this->project, UploadedFile::fake()->createWithContent('kontrak.pdf', $bytes))->assertSessionHasNoErrors();
    $attachment = Attachment::query()->sole();

    $response = $this->get("/attachments/{$attachment->id}")->assertOk();
    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Content-Security-Policy'))->toBe('sandbox')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('inline')->toContain('kontrak.pdf');
    expect($response->streamedContent())->toBe($bytes);

    $other = Company::factory()->create(['code' => 'C002']);
    $outsider = User::factory()->admin([$other])->create();
    $this->actingAs($outsider);
    $this->get("/attachments/{$attachment->id}")->assertNotFound();
    $this->delete("/attachments/{$attachment->id}")->assertNotFound();
    $this->post("/projects/{$this->project->id}/attachments", ['kind' => 'lainnya', 'file' => UploadedFile::fake()->createWithContent('a.pdf', $bytes)])->assertNotFound();
    $this->get('/attachments/abc')->assertNotFound();
})->group('T-ATT-01');

test('deleting removes the file and the record and logs the name and hash; company documents are not deleted here', function () {
    uploadTo($this->project, UploadedFile::fake()->createWithContent('faktur.pdf', "%PDF-1.4\n%%EOF\n"), 'faktur_pajak')->assertSessionHasNoErrors();
    $attachment = Attachment::query()->sole();

    $this->delete("/attachments/{$attachment->id}")->assertRedirect()->assertSessionHas('inertia.flash_data.toast.message', 'Unggahan dihapus.');
    expect(Attachment::query()->count())->toBe(0)->and(Storage::disk('local')->exists($attachment->path))->toBeFalse();
    expect(ActivityLog::query()->where('action', 'A-DOC-16')->value('changes'))
        ->toMatchArray(['file' => ['faktur.pdf', null], 'sha256' => [$attachment->sha256, null]]);

    $company = (new Attachment)->forceFill([
        'company_id' => $this->company->id, 'kind' => 'npwp', 'original_name' => 'npwp.pdf', 'path' => 'companies/x.pdf',
        'mime' => 'application/pdf', 'size_bytes' => 10, 'sha256' => str_repeat('b', 64),
    ]);
    $company->save();
    $this->delete("/attachments/{$company->id}")->assertNotFound();
    // Whether a file is the proof of an active payment or receipt is checked here once those records exist (S9, S11).
    expect($company->proofOf())->toBeNull();
})->group('T-ATT-01');

test('the client order dialog stores its scan as Pesanan klien with the order number and date; a refused order stores nothing', function () {
    $pdf = "%PDF-1.4\n%%EOF\n";
    $this->post("/projects/{$this->project->id}/client-order", [
        'client_order_kind' => 'spk', 'client_order_number' => 'SPK-9/CONTOH', 'client_order_date' => '2026-06-11',
        'file' => UploadedFile::fake()->createWithContent('spk.pdf', $pdf),
    ])->assertSessionHasErrors('client_order_date');
    expect(Attachment::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);

    $this->post("/projects/{$this->project->id}/client-order", [
        'client_order_kind' => 'spk', 'client_order_number' => 'SPK-9/CONTOH', 'client_order_date' => '2026-06-09',
        'file' => UploadedFile::fake()->createWithContent('spk.pdf', 'bukan pdf'),
    ])->assertSessionHasErrors('file');
    expect($this->project->fresh()->status->value)->toBe('quotation')->and(Storage::disk('local')->allFiles())->toBe([]);

    $this->post("/projects/{$this->project->id}/client-order", [
        'client_order_kind' => 'spk', 'client_order_number' => 'SPK-9/CONTOH', 'client_order_date' => '2026-06-09',
        'file' => UploadedFile::fake()->createWithContent('spk.pdf', $pdf),
    ])->assertSessionHasNoErrors();
    $scan = Attachment::query()->sole();
    expect($scan->kind)->toBe('pesanan_klien')->and($scan->reference_number)->toBe('SPK-9/CONTOH')
        ->and($scan->reference_date->toDateString())->toBe('2026-06-09');

    // Removing the order keeps the upload (A-PRJ-08).
    $this->delete("/projects/{$this->project->id}/client-order")->assertSessionHasNoErrors();
    expect(Attachment::query()->count())->toBe(1);
})->group('T-ATT-01');

test('a cancelled project takes no uploads; a future reference date is refused', function () {
    uploadTo($this->project, UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n"), 'pesanan_klien', ['reference_date' => '2026-06-11'])
        ->assertSessionHasErrors('reference_date');
    $this->project->forceFill(['status' => 'cancelled', 'cancel_reason' => 'Dibatalkan klien contoh', 'cancelled_at' => now()])->save();
    uploadTo($this->project, UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n"))->assertSessionHasErrors('file');
    expect(Attachment::query()->count())->toBe(0);
})->group('T-ATT-01');

test('NEW-05: the display name drops Unicode format characters and takes its extension from the detected type', function () {
    $pdf = "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n";
    uploadTo($this->project, UploadedFile::fake()->createWithContent("a\u{202E}fdp.exe", $pdf))->assertSessionHasNoErrors();
    uploadTo($this->project, UploadedFile::fake()->createWithContent("kon\u{200B}trak", $pdf))->assertSessionHasNoErrors();
    uploadTo($this->project, UploadedFile::fake()->createWithContent('foto.PDF.png', pngBytes()))->assertSessionHasNoErrors();

    $names = Attachment::query()->orderBy('id')->pluck('original_name')->all();
    expect($names)->toBe(['afdp.pdf', 'kontrak.pdf', 'foto.PDF.png']);
    foreach ($names as $name) {
        expect(preg_match('/\p{Cf}/u', $name))->toBe(0);
    }
})->group('T-ATT-01');
