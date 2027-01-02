<?php

namespace App\Support;

/** Optional, operator-provisioned product mark. Never use a company's document logo for the workspace. */
final class WorkspaceBrand
{
    public static function mark(bool $white = true): ?string
    {
        $encoded = config($white ? 'branding.white_png' : 'branding.color_png');
        if (is_string($encoded) && $encoded !== '' && strlen($encoded) <= 43692) {
            $mark = self::image(base64_decode($encoded, true));
            if ($mark !== null) {
                return $mark;
            }
        }

        $path = storage_path('app/private/branding/'.($white ? 'mark-white.png' : 'mark.png'));
        if (! is_file($path) || is_link($path) || ! is_readable($path)) {
            return null;
        }

        return self::image(file_get_contents($path, length: 32769));
    }

    private static function image(string|false $bytes): ?string
    {
        if ($bytes === false || $bytes === '' || strlen($bytes) > 32768 || (@getimagesizefromstring($bytes)[2] ?? null) !== IMAGETYPE_PNG) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode($bytes);
    }
}
