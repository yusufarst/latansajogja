<?php

namespace App\Domain\Reports;

use App\Domain\Imports\ImportTemplate;
use App\Support\BusinessDate;
use App\Support\SpreadsheetText;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use RuntimeException;
use Spatie\SimpleExcel\SimpleExcelWriter;

/**
 * The `.xlsx` of a {@see Report} (A-RPT-04): a sheet *Ringkasan* (title, filters, moment made, the headline figures, the
 * notes) and one sheet per {@see Section}, built from the very objects the screen shows, so rows and totals are equal.
 *
 * Cells are typed (docs/02 §11): money and counts are numbers (`#,##0`), quantities numbers (`#,##0.###`), dates date cells
 * (`dd-mm-yyyy`) and the moment of making a WIB date-time cell (`dd-mm-yyyy hh:mm`). Text is a plain string cell, never a
 * formula, and text that could be read as one is prefixed ({@see SpreadsheetText}).
 */
final class ReportWorkbook
{
    public const CONTENT_TYPE = ImportTemplate::CONTENT_TYPE;

    private const MONEY = '#,##0';

    private const QUANTITY = '#,##0.###';

    private const DATE = 'dd-mm-yyyy';

    private const DATE_TIME = 'dd-mm-yyyy hh:mm';

    /** The bytes of the file. */
    public static function bytes(Report $report, ?CarbonImmutable $madeAt = null): string
    {
        $path = tempnam(sys_get_temp_dir(), 'rpt');
        if ($path === false) {
            throw new RuntimeException('No temporary file for the report.');
        }

        try {
            $head = new Style(fontBold: true, backgroundColor: 'E7E6E6');
            $bold = new Style(fontBold: true);
            $excel = SimpleExcelWriter::create($path, 'xlsx')->noHeaderRow();

            $excel->nameCurrentSheet('Ringkasan');
            $excel->getWriter()->getCurrentSheet()->setColumnWidth(34, 1);
            $excel->getWriter()->getCurrentSheet()->setColumnWidth(24, 2);
            $excel->addRow(self::row([[$report->title, $bold]]));
            foreach ($report->filters as $filter) {
                $excel->addRow(self::row([$filter]));
            }
            $excel->addRow(self::row(['Dibuat pada', [self::madeAt($madeAt), new Style(format: self::DATE_TIME)]]));
            $excel->addRow(self::row([]));
            foreach ($report->summary as $figure) {
                $excel->addRow(self::row([$figure['label'], [$figure['value'], new Style(format: $figure['type'] === 'rupiah' ? self::MONEY : '0')]]));
            }
            $excel->addRow(self::row([]));
            foreach ($report->notes as $note) {
                $excel->addRow(self::row([['Catatan', $bold], $note]));
            }

            foreach ($report->sections as $section) {
                $excel->addNewSheetAndMakeItCurrent(self::sheetName($section->title));
                $sheet = $excel->getWriter()->getCurrentSheet();
                foreach ($section->columns as $i => $column) {
                    $sheet->setColumnWidth(match ($column['type']) {
                        'rupiah' => 18, 'date' => 14, 'int' => 14, 'qty' => 14, default => 28,
                    }, $i + 1);
                }
                $excel->addRow(self::row(array_map(fn (array $c) => [$c['label'], $head], $section->columns)));
                foreach ($section->rows as $row) {
                    $excel->addRow(self::row(array_map(fn (array $c) => self::typed($c['type'], $row[$c['key']] ?? null), $section->columns)));
                }
                if ($section->totals !== null) {
                    $cells = [];
                    foreach ($section->columns as $i => $c) {
                        $cells[] = $i === 0 ? ['Total', $bold] : self::typed($c['type'], $section->totals[$c['key']] ?? null, true);
                    }
                    $excel->addRow(self::row($cells));
                }
            }
            $excel->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    /** A value of a column type as a cell: a `[value, style]` pair. @return array{0: mixed, 1: Style|null} */
    private static function typed(string $type, mixed $value, bool $bold = false): array
    {
        $style = fn (?string $format) => new Style(fontBold: $bold, format: $format);
        if ($value === null || $value === '') {
            return [null, null];
        }

        return match ($type) {
            'rupiah' => [(int) $value, $style(self::MONEY)],
            'int' => [(int) $value, $style(null)],
            'qty' => [(float) $value, $style(self::QUANTITY)],
            'date' => [new DateTimeImmutable((string) $value.' 00:00:00'), $style(self::DATE)],
            default => [(string) $value, $bold ? $style(null) : null],
        };
    }

    /**
     * @param  list<mixed>  $cells  each a value, or a `[value, style]` pair; a string value is a plain string cell
     */
    private static function row(array $cells): Row
    {
        return new Row(array_map(function (mixed $cell) {
            [$value, $style] = is_array($cell) ? $cell : [$cell, null];
            if (is_string($value)) {
                $value = SpreadsheetText::safe($value);
            }

            return Cell::fromValue($value, $style, detectFormulas: false);
        }, $cells));
    }

    /** The moment of making as a WIB wall-clock date-time. */
    private static function madeAt(?CarbonImmutable $at): DateTimeImmutable
    {
        $now = ($at ?? CarbonImmutable::now())->setTimezone(BusinessDate::TIMEZONE);

        return new DateTimeImmutable($now->format('Y-m-d H:i:00'));
    }

    /** An Excel sheet name: at most 31 characters and none of `\ / ? * [ ] :`. */
    private static function sheetName(string $title): string
    {
        return mb_substr(trim((string) preg_replace('/[\\\\\/?*\[\]:]/', ' ', $title)), 0, 31);
    }
}
