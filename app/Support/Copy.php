<?php

namespace App\Support;

/** Fills the `{placeholder}` texts of the generated catalogue (lang/id/actions.php) with complete values. */
final class Copy
{
    /** @param  array<string, string|int>  $values */
    public static function action(string $actionId, string $key, array $values = []): string
    {
        return self::fill((string) __("actions.{$actionId}.{$key}"), $values);
    }

    /** @param  array<string, string|int>  $values */
    public static function fill(string $text, array $values): string
    {
        foreach ($values as $name => $value) {
            $text = str_replace('{'.$name.'}', (string) $value, $text);
        }

        return $text;
    }
}
