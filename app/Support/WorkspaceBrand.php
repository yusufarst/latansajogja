<?php

namespace App\Support;

/** Optional, operator-provisioned product mark. Never use a company's document logo for the workspace. */
final class WorkspaceBrand
{
    public static function mark(bool $white = true): ?string
    {
        $path = storage_path('app/private/branding/'.($white ? 'mark-white.png' : 'mark.png'));
        if (! is_file($path) || ! is_readable($path) || is_link($path)) {
            return null;
        }
        $bytes = file_get_contents($path, length: 32769);
        if ($bytes === false || strlen($bytes) > 32768 || (@getimagesizefromstring($bytes)[2] ?? null) !== IMAGETYPE_PNG) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode($bytes);
    }
}
