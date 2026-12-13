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

    /**
     * The name shown for a stored file (JOGJA-NEW-05): the picked name without any path, control or Unicode format
     * characters (such as a right-to-left override that disguises an extension), ending in the extension of the type
     * found in the content, and limited to 200 characters. It never types or locates the file.
     */
    public static function displayName(UploadedFile $file, string $extension, string $fallback = 'unggahan'): string
    {
        $name = basename(str_replace('\\', '/', (string) $file->getClientOriginalName()));
        $name = trim(preg_replace('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]+/u', '', $name) ?? '');
        $dot = strrpos($name, '.');
        $stem = $dot === false ? $name : substr($name, 0, $dot);
        $given = $dot === false ? '' : substr($name, $dot + 1);
        // A matching extension keeps its spelling (.PDF, .jpeg); any other is replaced by the detected one.
        if (in_array(strtolower($given), $extension === 'jpg' ? ['jpg', 'jpeg'] : [$extension], true)) {
            $extension = $given;
        }
        $stem = trim($stem, ' .');
        $suffix = '.'.$extension;

        return mb_substr($stem === '' ? $fallback : $stem, 0, 200 - mb_strlen($suffix)).$suffix;
    }
}
