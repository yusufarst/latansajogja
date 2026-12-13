<?php

use App\Models\Attachment;
use App\Models\Company;
use App\Models\CompanySignatory;
use App\Models\User;
use App\Support\CompanyImages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/* T-CO-03 Company images and documents judged by content (A-CO-03, A-CO-10, A-CO-11, BR-38, BR-40). */

beforeEach(function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->owner()->create())->withSession(['auth.password_confirmed_at' => time()]);
    $this->company = Company::factory()->create(['code' => 'C001']);
});

/** A real PNG built with GD, optionally followed by extra bytes. */
function pngFile(string $name = 'logo.png', string $append = '', int $w = 64, int $h = 32): UploadedFile
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 20, 40, 120));
    ob_start();
    imagepng($img);
    $bytes = (string) ob_get_clean();

    return UploadedFile::fake()->createWithContent($name, $bytes.$append);
}

/** A JPEG with a comment segment carrying fake metadata. */
function jpegWithMetadata(): UploadedFile
{
    $img = imagecreatetruecolor(40, 40);
    ob_start();
    imagejpeg($img);
    $bytes = (string) ob_get_clean();
    $comment = 'GPS-METADATA-SINTETIS';
    $segment = "\xFF\xFE".pack('n', strlen($comment) + 2).$comment;

    return UploadedFile::fake()->createWithContent('foto.jpg', substr($bytes, 0, 2).$segment.substr($bytes, 2));
}

test('a logo is re-encoded as PNG, content-addressed and logged', function () {
    $this->post("/settings/companies/{$this->company->id}/logo", ['logo' => pngFile()])->assertSessionHasNoErrors();

    $sha = $this->company->fresh()->logo_sha256;
    $path = CompanyImages::path($this->company, $sha);
    expect($sha)->toMatch('/^[0-9a-f]{64}$/')
        ->and(Storage::disk('local')->exists($path))->toBeTrue()
        ->and(hash('sha256', Storage::disk('local')->get($path)))->toBe($sha)
        ->and(getimagesizefromstring(Storage::disk('local')->get($path))['mime'])->toBe('image/png');
})->group('T-CO-03');

test('metadata is removed by re-encoding', function () {
    $this->post("/settings/companies/{$this->company->id}/logo", ['logo' => jpegWithMetadata()])->assertSessionHasNoErrors();

    $stored = Storage::disk('local')->get(CompanyImages::path($this->company, $this->company->fresh()->logo_sha256));
    expect($stored)->not->toContain('GPS-METADATA-SINTETIS');
})->group('T-CO-03');

test('SVG, HTML and markup-first files renamed .png are refused', function (string $content) {
    $this->post("/settings/companies/{$this->company->id}/logo", ['logo' => UploadedFile::fake()->createWithContent('logo.png', $content)])
        ->assertSessionHasErrors(['logo' => __('companies.image_invalid')]);
    expect($this->company->fresh()->logo_sha256)->toBeNull();
})->with([
    'svg' => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
    'html' => '<html><body><script>alert(1)</script></body></html>',
    'gif' => "GIF89a\x01\x00\x01\x00\x00\x00\x00;",
])->group('T-CO-03');

test('a polyglot with markup near the start is refused and markup further back is neutralised by re-encoding', function () {
    $this->post("/settings/companies/{$this->company->id}/logo", ['logo' => pngFile('logo.png', '<script>alert(1)</script>')])->assertSessionHasErrors('logo');
    $this->post("/settings/companies/{$this->company->id}/logo", ['logo' => pngFile('logo.png', str_repeat("\0", 5000).'<script>alert(1)</script>')])->assertSessionHasNoErrors();

    $stored = Storage::disk('local')->get(CompanyImages::path($this->company, $this->company->fresh()->logo_sha256));
    expect($stored)->not->toContain('<script>');
})->group('T-CO-03');

test('a logo above 2 MB is refused', function () {
    $this->post("/settings/companies/{$this->company->id}/logo", ['logo' => pngFile('logo.png', str_repeat("\0", 2 * 1024 * 1024))])
        ->assertSessionHasErrors('logo');
})->group('T-CO-03');

test('signature and stamp images stay off until the owner allows them (Q-08 default)', function () {
    config(['app.signature_images_allowed' => false]);

    $this->post("/settings/companies/{$this->company->id}/signature-images", ['image_types' => ['INV'], 'stamp' => pngFile('stempel.png')])->assertForbidden();
    $this->get("/settings/companies/{$this->company->id}")
        ->assertInertia(fn ($page) => $page->where('availability.A-CO-10.enabled', false));
    expect($this->company->fresh()->image_types)->toBe([]);
})->group('T-CO-03');

test('when allowed, signature and stamp images are stored per enabled type', function () {
    config(['app.signature_images_allowed' => true]);
    $signatory = CompanySignatory::query()->forceCreate(['company_id' => $this->company->id, 'name' => 'Penanda Satu', 'position' => 'Direktur', 'is_default' => true, 'is_active' => true, 'default_for_types' => []]);

    $this->post("/settings/companies/{$this->company->id}/signature-images", [
        'image_types' => ['INV', 'KW'], 'stamp' => pngFile('stempel.png'), 'signatory_id' => $signatory->id, 'signature' => pngFile('ttd.png', '', 80, 40),
    ])->assertSessionHasNoErrors();

    $company = $this->company->fresh();
    expect($company->image_types)->toBe(['INV', 'KW'])
        ->and($company->stamp_sha256)->not->toBeNull()
        ->and($signatory->fresh()->signature_sha256)->not->toBeNull();

    $this->post("/settings/companies/{$this->company->id}/signature-images", ['image_types' => ['XX']])->assertSessionHasErrors('image_types.0');
})->group('T-CO-03');

test('company documents accept PDF and images up to 10 MB judged by content', function () {
    $this->post("/settings/companies/{$this->company->id}/files", ['kind' => 'npwp', 'file' => UploadedFile::fake()->createWithContent('npwp.pdf', "%PDF-1.4\n%sintetis\n%%EOF")])
        ->assertSessionHasNoErrors();
    $this->post("/settings/companies/{$this->company->id}/files", ['kind' => 'nib', 'file' => pngFile('nib.png')])->assertSessionHasNoErrors();

    $files = Attachment::query()->where('company_id', $this->company->id)->orderBy('id')->get();
    expect($files->pluck('mime')->all())->toBe(['application/pdf', 'image/png'])
        ->and(Storage::disk('local')->exists($files[0]->path))->toBeTrue()
        ->and($files[0]->path)->not->toContain('npwp.pdf');

    foreach ([UploadedFile::fake()->createWithContent('npwp.pdf', '<html>bukan pdf</html>'), UploadedFile::fake()->create('besar.pdf', 10 * 1024 + 1, 'application/pdf')] as $bad) {
        $this->post("/settings/companies/{$this->company->id}/files", ['kind' => 'npwp', 'file' => $bad])->assertSessionHasErrors('file');
    }
    $this->post("/settings/companies/{$this->company->id}/files", ['kind' => 'ktp', 'file' => pngFile()])->assertSessionHasErrors('kind');
})->group('T-CO-03');

test('company documents need password confirmation and deleting removes the file', function () {
    $this->post("/settings/companies/{$this->company->id}/files", ['kind' => 'npwp', 'file' => pngFile('npwp.png')])->assertSessionHasNoErrors();
    $file = Attachment::query()->where('company_id', $this->company->id)->sole();

    $this->delete("/settings/companies/{$this->company->id}/files/{$file->id}")->assertSessionHas('inertia.flash_data.toast.message', __('companies.file_deleted'));
    expect(Attachment::query()->count())->toBe(0)->and(Storage::disk('local')->exists($file->path))->toBeFalse();

    $this->withSession(['auth.password_confirmed_at' => 0])
        ->post("/settings/companies/{$this->company->id}/files", ['kind' => 'npwp', 'file' => pngFile()])->assertRedirect('/user/confirm-password');
})->group('T-CO-03');

test('NEW-05: a company document keeps no format characters and is named after its detected type', function () {
    $this->post("/settings/companies/{$this->company->id}/files", ['kind' => 'npwp', 'file' => UploadedFile::fake()->createWithContent("npwp\u{202E}fdp.exe", "%PDF-1.4\n%sintetis\n%%EOF")])
        ->assertSessionHasNoErrors();

    expect(Attachment::query()->where('company_id', $this->company->id)->sole()->original_name)->toBe('npwpfdp.pdf');
})->group('T-CO-03');

