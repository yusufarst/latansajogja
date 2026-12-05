<?php

namespace App\Support\Uploads;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Business documents (PDF, JPG, PNG, WebP up to 10 MB), typed by content, never by name or browser type
 * (COMMON-STANDARD §11). Images are re-encoded without metadata; PDFs are stored as received.
 */
final class FileUpload
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    /** @return array{bytes: string, extension: string, mime: string, sha256: string, size: int} */
    public static function process(UploadedFile $file, string $field, string $message): array
    {
        $path = $file->getRealPath();
        $size = $file->getSize();
        if ($path === false || $size === false || $size <= 0 || $size > self::MAX_BYTES) {
            throw ValidationException::withMessages([$field => $message]);
        }
        $head = (string) file_get_contents($path, false, null, 0, 8);
        if (str_starts_with($head, '%PDF-')) {
            $bytes = (string) file_get_contents($path);

            return ['bytes' => $bytes, 'extension' => 'pdf', 'mime' => 'application/pdf', 'sha256' => hash('sha256', $bytes), 'size' => strlen($bytes)];
        }

        $image = ImageUpload::process($file, $field, ['image/png', 'image/jpeg', 'image/webp'], self::MAX_BYTES, $message);
        $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][$image['extension']];

        return [...$image, 'mime' => $mime, 'size' => strlen($image['bytes'])];
    }
}
