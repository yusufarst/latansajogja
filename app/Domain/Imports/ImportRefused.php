<?php

namespace App\Domain\Imports;

use RuntimeException;

/** An upload the import refuses; the message is the Indonesian text shown beside the file field (A-IMP-02). */
final class ImportRefused extends RuntimeException
{
    /** @param  array<string, string|int>  $replace */
    public static function because(string $key, array $replace = []): self
    {
        return new self((string) __("imports.{$key}", $replace));
    }
}
