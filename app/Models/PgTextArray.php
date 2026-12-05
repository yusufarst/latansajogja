<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;

/** Reads and writes a PostgreSQL `text[]` column of simple identifiers (document type codes). */
final class PgTextArray
{
    public static function attribute(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => self::parse($value),
            set: fn (array $value) => self::format($value),
        );
    }

    /** @return list<string> */
    public static function parse(?string $value): array
    {
        $inner = trim((string) $value, '{}');

        return $inner === '' ? [] : array_map(fn ($v) => trim($v, '"'), explode(',', $inner));
    }

    /** @param  list<string>  $values */
    public static function format(array $values): string
    {
        foreach ($values as $v) {
            if (preg_match('/^[A-Za-z0-9_]+$/', $v) !== 1) {
                throw new \InvalidArgumentException("Invalid array element {$v}.");
            }
        }

        return '{'.implode(',', array_values(array_unique($values))).'}';
    }
}
