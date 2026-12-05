<?php

namespace App\Support\Uploads;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * Company images (logo, signature, stamp): typed by content, refused above 24 megapixels from the header before GD
 * decodes them, turned upright, scaled to at most 2400 px and re-encoded, which drops all metadata (docs/02 §11,
 * COMMON-STANDARD §11). An SVG, HTML or polyglot file renamed `.png` fails the content check.
 */
final class ImageUpload
{
    public const MAX_MEGAPIXELS = 24_000_000;

    public const MAX_EDGE = 2400;

    /** @var array<string, string> detected MIME type => extension */
    private const TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    /**
     * @param  list<string>  $allowed  MIME types accepted for this upload
     * @return array{bytes: string, extension: string, sha256: string}
     */
    public static function process(UploadedFile $file, string $field, array $allowed, int $maxBytes, string $message, bool $asPng = false): array
    {
        $path = $file->getRealPath();
        $size = $file->getSize();
        if ($path === false || $size === false || $size <= 0 || $size > $maxBytes) {
            throw ValidationException::withMessages([$field => $message]);
        }
        $info = @getimagesize($path);
        $mime = $info['mime'] ?? null;
        if ($info === false || ! in_array($mime, $allowed, true) || ! isset(self::TYPES[$mime])) {
            throw ValidationException::withMessages([$field => $message]);
        }
        if ($info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_MEGAPIXELS) {
            throw ValidationException::withMessages([$field => $message]);
        }
        // Markup at the start (an HTML or SVG file renamed .png) is refused; anything appended later is dropped by re-encoding.
        $head = (string) file_get_contents($path, false, null, 0, 4096);
        if (preg_match('/<\s*(html|svg|script|\?xml)/i', $head) === 1) {
            throw ValidationException::withMessages([$field => $message]);
        }

        try {
            $image = ImageManager::usingDriver(GdDriver::class)->decodePath($path)->orient()->scaleDown(self::MAX_EDGE, self::MAX_EDGE);
            // Company images become PNG: transparency is kept and the content-addressed name needs no extension column.
            $extension = $asPng ? 'png' : self::TYPES[$mime];
            $encoded = match ($extension) {
                'png' => $image->encodeUsingFormat(Format::PNG),
                'webp' => $image->encodeUsingFormat(Format::WEBP, quality: 90),
                default => $image->encodeUsingFormat(Format::JPEG, quality: 90),
            };
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => $message]);
        }
        $bytes = (string) $encoded;

        return ['bytes' => $bytes, 'extension' => $extension, 'sha256' => hash('sha256', $bytes)];
    }
}
