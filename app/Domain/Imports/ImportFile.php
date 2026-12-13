<?php

namespace App\Domain\Imports;

use DateInterval;
use DateTimeInterface;
use DOMDocument;
use DOMXPath;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\TextRunCell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;
use ZipArchive;

/**
 * Reads an uploaded .xlsx into plain text cells (A-IMP-02). The file is untrusted, so it is checked before anything is parsed:
 *
 * 1. at most 5 MB, and a zip by its first bytes (a legacy .xls or a password-protected workbook is a different container);
 * 2. the zip directory only: at most 5,000 entries and at most 50 MB once unpacked (a zip bomb is refused before any entry is
 *    read), no macro part, and a `[Content_Types].xml` that names an Excel workbook;
 * 3. the first sheet is read as text, row by row: a formula cell contributes its stored result (or, saved without one, its own
 *    text) and is never calculated, text that looks like a formula stays text, and at most 5,000 non-empty data rows are accepted.
 *
 * The file name and the extension are never trusted.
 */
final class ImportFile
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    /** The most the entries of the zip may add up to once unpacked. */
    public const MAX_INFLATED = 50 * 1024 * 1024;

    public const MAX_ROWS = 5000;

    private const MAX_ENTRIES = 5000;

    /** The last Excel row looked at: an empty sheet with one stray cell far down is not scanned to its end. */
    private const SCAN_ROWS = 100000;

    private const WORKBOOK = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml';

    /**
     * @return list<array{row: int, cells: array<string, string|null>}> the non-empty data rows with their Excel row numbers
     *
     * @throws ImportRefused
     */
    public static function rows(string $path, ImportKind $kind, ?int $reportedSize = null): array
    {
        self::inspect($path, $reportedSize);

        $headers = $kind->headers();
        $columns = null;
        $rows = [];
        $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $number => $row) {
                    if ($number > self::SCAN_ROWS) {
                        throw ImportRefused::because('file_rows');
                    }
                    if ($columns === null) {
                        $columns = self::columns($row->cells, $headers);
                        $missing = array_values(array_diff($headers, array_keys($columns)));
                        if ($missing !== []) {
                            throw ImportRefused::because('file_headers', ['kolom' => implode(', ', $missing)]);
                        }

                        continue;
                    }
                    $cells = [];
                    foreach ($columns as $header => $index) {
                        $cells[$header] = isset($row->cells[$index]) ? self::text($row->cells[$index]) : null;
                    }
                    if (array_filter($cells, fn ($cell) => $cell !== null) === []) {
                        continue;
                    }
                    if (count($rows) >= self::MAX_ROWS) {
                        throw ImportRefused::because('file_rows');
                    }
                    $rows[] = ['row' => (int) $number, 'cells' => $cells];
                }
                break; // only the first sheet
            }
        } catch (ImportRefused $e) {
            throw $e;
        } catch (Throwable) {
            throw ImportRefused::because('file_format');
        } finally {
            try {
                $reader->close();
            } catch (Throwable) {
                // never opened, or already closed
            }
        }
        if ($columns === null) {
            throw ImportRefused::because('file_headers', ['kolom' => implode(', ', $headers)]);
        }

        return $rows;
    }

    /** Everything that can be said about the file from its size and its zip directory, without unpacking an entry. */
    private static function inspect(string $path, ?int $reportedSize): void
    {
        $size = @filesize($path);
        if ($size === false) {
            throw ImportRefused::because('file_format');
        }
        // The larger of the bytes on disk and the size the upload reported, so neither can talk the limit down.
        $size = max($size, $reportedSize ?? 0);
        if ($size > self::MAX_BYTES) {
            throw ImportRefused::because('file_size');
        }
        if (@file_get_contents($path, false, null, 0, 4) !== "PK\x03\x04") {
            throw ImportRefused::because('file_format');
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw ImportRefused::because('file_format');
        }
        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                throw ImportRefused::because('file_format');
            }
            $inflated = 0;
            $macro = false;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat === false) {
                    throw ImportRefused::because('file_format');
                }
                $inflated += (int) $stat['size'];
                if ($inflated > self::MAX_INFLATED) {
                    throw ImportRefused::because('file_inflated');
                }
                $macro = $macro || preg_match('#^xl/(vbaProject\.bin|macrosheets/)#i', (string) $stat['name']) === 1;
            }

            $types = $zip->getFromName('[Content_Types].xml', 1024 * 1024);
            if ($types === false || preg_match('/<!(DOCTYPE|ENTITY)/i', $types) === 1) {
                throw ImportRefused::because('file_format');
            }
            $document = new DOMDocument;
            $previous = libxml_use_internal_errors(true);
            $parsed = $document->loadXML($types, LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            if (! $parsed) {
                throw ImportRefused::because('file_format');
            }
            $workbook = null;
            foreach ((new DOMXPath($document))->query('//*[local-name()="Override" or local-name()="Default"]') ?: [] as $node) {
                $type = $node->getAttribute('ContentType');
                $macro = $macro || stripos($type, 'macroEnabled') !== false || stripos($type, 'vbaProject') !== false;
                if ($node->getAttribute('PartName') === '/xl/workbook.xml') {
                    $workbook = $type;
                }
            }
            if ($macro) {
                throw ImportRefused::because('file_macro');
            }
            if ($workbook !== self::WORKBOOK) {
                throw ImportRefused::because('file_format');
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * The column of each template header found in the first row: names are trimmed, spaces collapsed and case ignored, any
     * order, extra columns ignored; the first of two columns of one name wins.
     *
     * @param  array<int, Cell>  $cells
     * @param  list<string>  $headers
     * @return array<string, int> header => column index
     */
    private static function columns(array $cells, array $headers): array
    {
        $found = [];
        foreach ($cells as $index => $cell) {
            $name = Importer::key((string) self::text($cell));
            if ($name !== '' && ! isset($found[$name])) {
                $found[$name] = $index;
            }
        }
        $columns = [];
        foreach ($headers as $header) {
            if (isset($found[Importer::key($header)])) {
                $columns[$header] = $found[Importer::key($header)];
            }
        }

        return $columns;
    }

    /** A cell as the text a person sees: numbers without exponent noise, no control characters, trimmed; empty is null. */
    private static function text(Cell $cell): ?string
    {
        $value = match (true) {
            // The stored result of a formula, never an evaluation. The reader also turns any text starting with `=` into a
            // formula cell without a result, so such a cell is its text: `=Dinas` stays `=Dinas`, and a formula saved without
            // a result is kept as the text of the formula.
            $cell instanceof FormulaCell => $cell->getComputedValue() ?? $cell->getValue(),
            $cell instanceof TextRunCell => $cell->getStringValue(),
            default => $cell->getValue(),
        };
        $text = match (true) {
            $value === null || is_array($value) || $value instanceof DateInterval => '',
            is_bool($value) => $value ? 'Ya' : 'Tidak',
            is_int($value) => (string) $value,
            is_float($value) => is_finite($value) ? rtrim(rtrim(sprintf('%.15F', $value), '0'), '.') : '',
            $value instanceof DateTimeInterface => $value->format($value->format('H:i:s') === '00:00:00' ? 'Y-m-d' : 'Y-m-d H:i:s'),
            default => (string) $value,
        };
        $text = preg_replace(['/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '/[\x{00A0}\x{200B}\x{FEFF}]/u'], ['', ' '], $text) ?? '';
        $text = trim($text);

        return $text === '' ? null : $text;
    }
}
