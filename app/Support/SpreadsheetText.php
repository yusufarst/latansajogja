<?php

namespace App\Support;

/**
 * The formula-injection guard of every Excel file the app writes (docs/02 §11, COMMON-STANDARD §11): text that a spreadsheet
 * program could read as a formula (it starts with `=`, `+`, `-`, `@`, a tab or a carriage return) is written with a leading
 * apostrophe, so it shows as typed and never runs. Numbers and dates are typed cells and are never passed through here.
 */
final class SpreadsheetText
{
    public static function safe(string $text): string
    {
        return $text !== '' && strpbrk($text[0], "=+-@\t\r") !== false ? "'".$text : $text;
    }
}
