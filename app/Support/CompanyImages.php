<?php

namespace App\Support;

use App\Models\Company;
use App\Support\Uploads\ImageUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * Logos, signatures and stamps on the private volume: `companies/{company}/images/{sha256}.png`, content-addressed
 * and never overwritten, so a final document keeps the exact image it pinned (docs/02 §11, BR-38).
 */
final class CompanyImages
{
    public static function path(Company $company, string $sha256): string
    {
        return "companies/{$company->id}/images/{$sha256}.png";
    }

    /** Validates, re-encodes as PNG and stores the image; returns its SHA-256. */
    public static function store(Company $company, UploadedFile $file, string $field, int $maxBytes, string $message): string
    {
        $image = ImageUpload::process($file, $field, ['image/png', 'image/jpeg', 'image/webp'], $maxBytes, $message, asPng: true);
        $path = self::path($company, $image['sha256']);
        if (! Storage::disk('local')->exists($path)) {
            Storage::disk('local')->put($path, $image['bytes']);
        }

        return $image['sha256'];
    }

    /** A small PNG data URI for the settings preview (never the stored file's URL). */
    public static function previewDataUri(Company $company, ?string $sha256, int $maxEdge = 480): ?string
    {
        if ($sha256 === null || ! Storage::disk('local')->exists($path = self::path($company, $sha256))) {
            return null;
        }
        $image = ImageManager::usingDriver(GdDriver::class)->decodePath(Storage::disk('local')->path($path))->scaleDown($maxEdge, $maxEdge);

        return 'data:image/png;base64,'.base64_encode((string) $image->encodeUsingFormat(Format::PNG));
    }
}
