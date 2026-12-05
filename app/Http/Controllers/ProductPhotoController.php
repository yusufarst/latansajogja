<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\ProductPhotos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A-MD-11 Lihat foto barang: the WebP behind a hash URL, private and immutable (COMMON-STANDARD §3.7). */
class ProductPhotoController extends Controller
{
    public function show(Request $request, Product $product, string $size): StreamedResponse
    {
        abort_unless(in_array($size, ['thumb', 'full'], true), 404);
        abort_unless($product->photo_sha256 !== null && hash_equals($product->photo_sha256, (string) $request->query('v', '')), 404);
        $path = ProductPhotos::path($product->photo_sha256, $size);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Content-Type' => 'image/webp',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }
}
