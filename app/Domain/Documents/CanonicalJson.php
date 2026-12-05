<?php

namespace App\Domain\Documents;

/**
 * Canonical JSON (docs/02 §6.5): object keys sorted at every level, UTF-8 unescaped, integers as numbers; quantities
 * and rates are already strings in the snapshot. Lists keep their order.
 */
final class CanonicalJson
{
    public static function encode(array $data): string
    {
        return json_encode(self::sort($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function hash(array $data): string
    {
        return hash('sha256', self::encode($data));
    }

    private static function sort(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(self::sort(...), $value);
    }
}
