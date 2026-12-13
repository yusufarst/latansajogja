<?php

namespace App\Domain\Imports;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use Spatie\SimpleExcel\SimpleExcelWriter;

/**
 * The downloadable template of one kind (A-IMP-01): sheet `Data` with the header row and one synthetic example row, sheet
 * `Petunjuk` with the rule of every column. The cells are written as plain values, never as formulas, and no cell comes from
 * stored data, so a template carries nothing but its fixed text.
 */
final class ImportTemplate
{
    public const CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** The bytes of the .xlsx file. */
    public static function bytes(ImportKind $kind): string
    {
        $importer = $kind->importer();
        $path = tempnam(sys_get_temp_dir(), 'tpl');
        if ($path === false) {
            throw new \RuntimeException('No temporary file for the template.');
        }

        try {
            $head = new Style(fontBold: true, backgroundColor: 'E7E6E6');
            $wrap = new Style(shouldWrapText: true);
            $excel = SimpleExcelWriter::create($path, 'xlsx')->noHeaderRow();

            $excel->nameCurrentSheet((string) __('imports.sheet_data'));
            $excel->getWriter()->getCurrentSheet()->setColumnWidth(24, ...range(1, count($importer->headers())));
            $excel->addRow(self::row($importer->headers(), $head));
            $excel->addRow(self::row(array_map(fn (string $header) => $importer->example()[$header] ?? null, $importer->headers())));

            $excel->addNewSheetAndMakeItCurrent((string) __('imports.sheet_instructions'));
            $sheet = $excel->getWriter()->getCurrentSheet();
            $sheet->setColumnWidth(18, 1);
            $sheet->setColumnWidth(24, 2);
            $sheet->setColumnWidth(100, 3);
            $excel->addRow(self::row((array) __('imports.column_head'), $head));
            foreach ($importer->instructions() as $line) {
                $excel->addRow(self::row($line, $wrap));
            }
            $excel->addRow(self::row([]));
            foreach ((array) __('imports.notes') as $i => $note) {
                $excel->addRow(self::row([$i === 0 ? 'Catatan' : null, null, $note], $wrap));
            }
            $excel->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    /** @param  array<int, string|int|null>  $values */
    private static function row(array $values, ?Style $style = null): Row
    {
        return new Row(array_map(fn ($value) => Cell::fromValue($value, $style, detectFormulas: false), array_values($values)));
    }
}
