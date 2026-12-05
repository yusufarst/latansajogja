<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * Product photos (BR-110, COMMON-STANDARD §3.7): typed by content, at most 10 MB and 24 megapixels (read from the
 * header before decoding), turned upright and re-encoded without metadata as `products/{sha256}.webp` (long edge
 * ≤ 1600 px) and `products/{sha256}-thumb.webp` (320 px square), where the hash is that of the stored photo.
 */
final class ProductPhotos
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    public const MAX_PIXELS = 24_000_000;

    public const FULL_EDGE = 1600;

    public const THUMB_EDGE = 320;

    private const ALLOWED = ['image/jpeg', 'image/png', 'image/webp'];

    public static function path(string $sha256, string $size): string
    {
        return $size === 'thumb' ? "products/{$sha256}-thumb.webp" : "products/{$sha256}.webp";
    }

    /** Validates and stores the photo; returns the hash to save in `products.photo_sha256`. */
    public static function store(UploadedFile $file, string $field = 'photo'): string
    {
        $path = $file->getRealPath();
        $size = $file->getSize();
        if ($path === false || $size === false || $size <= 0) {
            throw ValidationException::withMessages([$field => __('masterdata.photo_type')]);
        }
        if ($size > self::MAX_BYTES) {
            throw ValidationException::withMessages([$field => __('masterdata.photo_size')]);
        }
        $info = @getimagesize($path);
        if ($info === false || ! in_array($info['mime'] ?? null, self::ALLOWED, true) || $info[0] < 1 || $info[1] < 1) {
            throw ValidationException::withMessages([$field => __('masterdata.photo_type')]);
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw ValidationException::withMessages([$field => __('masterdata.photo_pixels')]);
        }
        // Markup at the start (an SVG or HTML file renamed .jpg) is refused; anything later is dropped by re-encoding.
        if (preg_match('/<\s*(html|svg|script|\?xml)/i', (string) file_get_contents($path, false, null, 0, 4096)) === 1) {
            throw ValidationException::withMessages([$field => __('masterdata.photo_type')]);
        }

        try {
            $manager = ImageManager::usingDriver(GdDriver::class);
            $full = (string) $manager->decodePath($path)->orient()->scaleDown(self::FULL_EDGE, self::FULL_EDGE)
                ->encodeUsingFormat(Format::WEBP, quality: 85);
            $thumb = (string) $manager->decodePath($path)->orient()->cover(self::THUMB_EDGE, self::THUMB_EDGE)
                ->encodeUsingFormat(Format::WEBP, quality: 80);
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => __('masterdata.photo_type')]);
        }

        $sha = hash('sha256', $full);
        $disk = Storage::disk('local');
        if (! $disk->exists(self::path($sha, 'full'))) {
            $disk->put(self::path($sha, 'full'), $full);
            $disk->put(self::path($sha, 'thumb'), $thumb);
        }

        return $sha;
    }
}
