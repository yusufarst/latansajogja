<?php

namespace App\Domain\Imports;

use Illuminate\Database\Eloquent\Model;

/**
 * Plans and writes the rows of one import kind. `plan()` validates every row against the template rules and the data as it is
 * now (batched lookups, never one query per row) and says whether the row would be new, an update or an error; it writes
 * nothing. `write()` stores one planned row; the caller runs it inside the apply transaction.
 *
 * The rules shared by every kind (docs/05-FLOWS.md §5.6, owner decisions of JOGJA-GAP-011):
 * - a record is matched by code, else by its name after trimming, collapsing spaces and ignoring case;
 * - an empty cell keeps the stored value, so an import never erases data, never removes a barcode and never changes the
 *   active state of a record;
 * - a matched row is counted as updated, and nothing is written for it when no value differs.
 */
abstract class Importer
{
    /** The longest a name may be, as on the forms. */
    protected const NAME_MAX = 255;

    /** @return list<string> */
    abstract public function headers(): array;

    /** @return array<string, string|int> the synthetic example row of the template, by header */
    abstract public function example(): array;

    /** @return list<array{0: string, 1: string, 2: string}> column, whether it is required, its rule: the instructions sheet */
    abstract public function instructions(): array;

    /**
     * @param  list<array{row: int, cells: array<string, string|null>}>  $rows  the data rows, with their Excel row numbers
     * @param  bool  $lock  lock the matched records (the apply, inside its transaction)
     * @return list<array<string, mixed>> one planned row per input row, in order
     */
    abstract public function plan(array $rows, bool $lock = false): array;

    /** Stores one planned row that is not an error: creates it, or fills the matched record with the values of the file. */
    abstract public function write(array $planned, int $userId): void;

    /** @return list<array{0: string, 1: string, 2: string}> the rows of the instructions sheet of a kind, from lang/id/imports.php */
    protected static function fromLang(string $kind): array
    {
        $rows = [];
        foreach ((array) __("imports.columns.{$kind}") as $column => [$required, $rule]) {
            $rows[] = [$column, $required, $rule];
        }

        return $rows;
    }

    /** The key two names share when they are the same name: trimmed, spaces collapsed, lower case (as the duplicate warnings). */
    public static function key(string $name): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($name)));
    }

    /** The same key in SQL, for a name column. */
    public static function keySql(string $column = 'name'): string
    {
        return "regexp_replace(lower(btrim({$column})), '\\s+', ' ', 'g')";
    }

    /** @param  array<string, string|int>  $replace */
    protected static function reason(string $key, array $replace = []): string
    {
        return (string) __("imports.{$key}", $replace);
    }

    protected static function required(string $column): string
    {
        return self::reason('required', ['kolom' => $column]);
    }

    protected static function tooLong(string $column, int $max): string
    {
        return self::reason('max', ['kolom' => $column, 'max' => $max]);
    }

    /**
     * One planned row. The status follows the reasons and the match; `values` are the attributes to write and `match` the
     * record they go to. Everything but `cells`, `values` and `match` is what the page shows and the preview stores.
     *
     * @param  array<string, string|null>  $cells
     * @param  list<string>  $reasons
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $extra  more state that `write()` needs (not stored)
     * @return array<string, mixed>
     */
    protected static function planned(int $row, array $cells, string $name, ?string $code, array $reasons, ?Model $match, array $values, array $extra = []): array
    {
        return [
            'row' => $row,
            'status' => $reasons !== [] ? 'error' : ($match !== null ? 'updated' : 'new'),
            'name' => mb_substr($name, 0, self::NAME_MAX),
            'code' => $code === null ? null : mb_substr($code, 0, 64),
            'reasons' => $reasons,
            'cells' => array_filter($cells, fn ($cell) => $cell !== null),
            'values' => $values,
            'match' => $match,
            ...$extra,
        ];
    }
}
