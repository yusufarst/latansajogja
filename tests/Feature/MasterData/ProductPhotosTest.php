<?php

use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Support\ProductPhotos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/* T-PRD-02 Product photos (A-MD-07, A-MD-11, BR-110; COMMON-STANDARD §3.7). */

beforeEach(function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->admin([Company::factory()->create()->id])->create());
});

/** A JPEG with EXIF orientation 6 (rotate 90°) and a comment that stands in for location metadata. */
function orientedJpeg(int $w = 80, int $h = 40): UploadedFile
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
    ob_start();
    imagejpeg($img, null, 90);
    $jpeg = (string) ob_get_clean();
    $tiff = "MM\x00\x2A\x00\x00\x00\x08"."\x00\x01"."\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06\x00\x00"."\x00\x00\x00\x00";
    $exif = "Exif\x00\x00".$tiff;
    $app1 = "\xFF\xE1".pack('n', strlen($exif) + 2).$exif;
    $comment = 'GPS-LOKASI-SINTETIS';
    $com = "\xFF\xFE".pack('n', strlen($comment) + 2).$comment;

    return UploadedFile::fake()->createWithContent('foto.jpg', substr($jpeg, 0, 2).$app1.$com.substr($jpeg, 2));
}

/** A PNG whose header claims the given size, without pixel data: refused before decoding. */
function pngHeaderOnly(int $w, int $h): UploadedFile
{
    $ihdr = 'IHDR'.pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0);
    $bytes = "\x89PNG\r\n\x1a\n".pack('N', 13).$ihdr.pack('N', crc32($ihdr));

    return UploadedFile::fake()->createWithContent('besar.png', $bytes);
}

function photoProduct(array $o = []): array
{
    return ['name' => 'Toner Printer', 'kind' => 'goods', 'code' => 'P900001', 'unit' => 'pcs', 'default_price' => 450000, 'track_stock' => false, 'barcodes' => [], ...$o];
}

test('a photo is stored upright as a WebP and a 320 px thumbnail without metadata; only the hash is saved', function () {
    $this->post('/products', photoProduct(['photo' => orientedJpeg()]))->assertSessionHasNoErrors();
    $product = Product::query()->sole();
    $sha = $product->photo_sha256;

    $full = Storage::disk('local')->get(ProductPhotos::path($sha, 'full'));
    $thumb = Storage::disk('local')->get(ProductPhotos::path($sha, 'thumb'));
    $fullInfo = getimagesizefromstring($full);
    $thumbInfo = getimagesizefromstring($thumb);

    expect(hash('sha256', $full))->toBe($sha)
        ->and($fullInfo['mime'])->toBe('image/webp')
        ->and([$fullInfo[0], $fullInfo[1]])->toBe([40, 80])
        ->and([$thumbInfo[0], $thumbInfo[1]])->toBe([320, 320])
        ->and($full.$thumb)->not->toContain('GPS-LOKASI-SINTETIS')
        ->and($full.$thumb)->not->toContain('Exif');

    $this->get("/products/{$product->id}")->assertInertia(fn ($page) => $page
        ->where('product.photo_url', "/products/{$product->id}/photo/full?v={$sha}")
        ->where('product.thumb_url', "/products/{$product->id}/photo/thumb?v={$sha}"));
    $row = DB::table('products')->where('id', $product->id)->first();
    expect(json_encode($row))->not->toContain('base64')->not->toContain('data:image');
})->group('T-PRD-02');

test('large photos are scaled to 1600 px', function () {
    $img = imagecreatetruecolor(2400, 1200);
    ob_start();
    imagejpeg($img, null, 70);
    $file = UploadedFile::fake()->createWithContent('besar.jpg', (string) ob_get_clean());

    $this->post('/products', photoProduct(['photo' => $file]))->assertSessionHasNoErrors();
    $info = getimagesizefromstring(Storage::disk('local')->get(ProductPhotos::path(Product::query()->sole()->photo_sha256, 'full')));
    expect([$info[0], $info[1]])->toBe([1600, 800]);
})->group('T-PRD-02');

test('a renamed PDF, an SVG, HTML, a file above 10 MB or an image above 24 megapixels gives the field error and nothing else changes', function (Closure $file, string $message) {
    $this->post('/products', photoProduct(['photo' => $file()]))->assertSessionHasErrors(['photo' => $message]);
    expect(Product::query()->count())->toBe(0);
})->with([
    'pdf' => [fn () => UploadedFile::fake()->createWithContent('foto.jpg', "%PDF-1.4\n%%EOF"), 'Format foto harus JPG, PNG, atau WebP.'],
    'svg' => [fn () => UploadedFile::fake()->createWithContent('foto.png', '<svg xmlns="http://www.w3.org/2000/svg"/>'), 'Format foto harus JPG, PNG, atau WebP.'],
    'html' => [fn () => UploadedFile::fake()->createWithContent('foto.webp', '<html><script>alert(1)</script></html>'), 'Format foto harus JPG, PNG, atau WebP.'],
    'gif' => [fn () => UploadedFile::fake()->createWithContent('foto.png', "GIF89a\x01\x00\x01\x00\x00\x00\x00;"), 'Format foto harus JPG, PNG, atau WebP.'],
    'over 10 MB' => [fn () => UploadedFile::fake()->create('foto.jpg', 10 * 1024 + 1, 'image/jpeg'), 'Ukuran foto maksimal 10 MB. Pilih foto lain.'],
    '24.5 MP' => [fn () => pngHeaderOnly(7000, 3500), 'Foto lebih dari 24 megapiksel. Pilih foto lain.'],
])->group('T-PRD-02');

test('an update keeps every field when the photo is refused, replaces or removes the photo, and prune deletes unused files', function () {
    $this->post('/products', photoProduct(['photo' => orientedJpeg()]));
    $product = Product::query()->sole();
    $old = $product->photo_sha256;

    $this->patch("/products/{$product->id}", photoProduct(['name' => 'Nama baru', 'photo' => pngHeaderOnly(7000, 3500), 'version' => 1]))->assertSessionHasErrors('photo');
    expect($product->fresh()->name)->toBe('Toner Printer')->and($product->fresh()->photo_sha256)->toBe($old);

    $this->patch("/products/{$product->id}", photoProduct(['photo' => orientedJpeg(60, 60), 'version' => 1]))->assertSessionHasNoErrors();
    $new = $product->fresh()->photo_sha256;
    expect($new)->not->toBe($old);

    // The old files stay for 24 hours, then app:prune removes them; the photo in use is kept.
    $this->artisan('app:prune')->assertSuccessful();
    expect(Storage::disk('local')->exists(ProductPhotos::path($old, 'full')))->toBeTrue();
    $this->artisan('app:prune', ['--grace' => 0])->assertSuccessful();
    expect(Storage::disk('local')->exists(ProductPhotos::path($old, 'full')))->toBeFalse()
        ->and(Storage::disk('local')->exists(ProductPhotos::path($old, 'thumb')))->toBeFalse()
        ->and(Storage::disk('local')->exists(ProductPhotos::path($new, 'full')))->toBeTrue();

    $this->patch("/products/{$product->id}", photoProduct(['remove_photo' => true, 'version' => 2]))->assertSessionHasNoErrors();
    expect($product->fresh()->photo_sha256)->toBeNull();
})->group('T-PRD-02');

test('photos are served to signed-in users only, immutable behind the current hash', function () {
    $this->post('/products', photoProduct(['photo' => orientedJpeg()]));
    $product = Product::query()->sole();
    $sha = $product->photo_sha256;

    $response = $this->get("/products/{$product->id}/photo/thumb?v={$sha}");
    $response->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->headers->get('Cache-Control'))->toContain('private')->toContain('max-age=31536000')->toContain('immutable');
    $this->get("/products/{$product->id}/photo/full?v={$sha}")->assertOk();

    $this->get("/products/{$product->id}/photo/full?v=".str_repeat('0', 64))->assertNotFound();
    $this->get("/products/{$product->id}/photo/full")->assertNotFound();
    $this->get("/products/{$product->id}/photo/original?v={$sha}")->assertNotFound();
    $without = Product::factory()->create();
    $this->get("/products/{$without->id}/photo/thumb?v={$sha}")->assertNotFound();

    auth()->logout();
    $this->get("/products/{$product->id}/photo/thumb?v={$sha}")->assertRedirect('/login');
})->group('T-PRD-02');
