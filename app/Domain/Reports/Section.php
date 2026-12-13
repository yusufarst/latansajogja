<?php

namespace App\Domain\Reports;

/**
 * One table of a report: the unit the screen draws and the export writes as one sheet, so both read the same rows and totals.
 *
 * A column is `{key, label, type}`; `type` tells both outputs how to show the value: `text`, `rupiah` (integer rupiah),
 * `int` (a count or a number of days), `date` (a business date `Y-m-d`) and `qty` (a decimal quantity as text). A row is
 * keyed by column key and may carry more keys that are not columns (`href` of the screen, `bucket`). `totals` holds the
 * totals row by column key; its first column reads *Total* in both outputs.
 */
final readonly class Section
{
    /**
     * @param  list<array{key: string, label: string, type: string}>  $columns
     * @param  list<array<string, int|string|null>>  $rows
     * @param  array<string, int|string|null>|null  $totals
     */
    public function __construct(
        public string $key,
        public string $title,
        public array $columns,
        public array $rows,
        public ?array $totals = null,
        public ?string $empty = null,
    ) {}

    /** @return array{key: string, title: string, columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, int|string|null>>, totals: array<string, int|string|null>|null, empty: string|null} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'title' => $this->title, 'columns' => $this->columns, 'rows' => $this->rows, 'totals' => $this->totals, 'empty' => $this->empty];
    }

    /** A column definition. @return array{key: string, label: string, type: string} */
    public static function column(string $key, string $label, string $type = 'text'): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type];
    }
}
