<?php

namespace Tests\Support;

use DOMDocument;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use ZipArchive;

/**
 * Builds and reads small `.xlsx` files for the import tests (T-IMP-01), with `ZipArchive` and `DOMDocument` only, so a test
 * never depends on the library under test and can make the files a library refuses to write: a formula cell, a macro-enabled
 * workbook, a zip that is no workbook. Nothing is committed as a binary fixture; every file is made at runtime from synthetic
 * rows. Strings are shared strings, as Excel writes them; a number is a typed numeric cell.
 *
 * A row is a list of cells: `null` leaves the cell empty, a string is text (also when it starts with `= + - @`), an int or
 * a float is a numeric cell, and `['formula' => '1+1']` is a real formula cell (optionally with a `cached` value).
 */
final class Xlsx
{
    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const PKG_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

    /**
     * A workbook with the given sheets.
     *
     * @param  array<string, list<list<mixed>>>  $sheets  sheet name => rows
     * @param  bool  $macro  a macro-enabled workbook (`.xlsm` content): the macro content type and a `vbaProject.bin`
     */
    public static function bytes(array $sheets, bool $macro = false): string
    {
        $names = array_keys($sheets);
        $strings = [];
        $sheetXml = [];
        foreach (array_values($sheets) as $i => $rows) {
            $sheetXml[$i + 1] = self::sheet($rows, $strings);
        }

        $workbookType = $macro
            ? 'application/vnd.ms-excel.sheet.macroEnabled.main+xml'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml';
        $types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .($macro ? '<Default Extension="bin" ContentType="application/vnd.ms-office.vbaProject"/>' : '')
            .'<Override PartName="/xl/workbook.xml" ContentType="'.$workbookType.'"/>'
            .implode('', array_map(fn ($n) => '<Override PartName="/xl/worksheets/sheet'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>', array_keys($sheetXml)))
            .'<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
            .'</Types>';

        $sheetList = '';
        $workbookRels = '';
        foreach ($names as $i => $name) {
            $n = $i + 1;
            $sheetList .= '<sheet name="'.self::esc($name).'" sheetId="'.$n.'" r:id="rId'.$n.'"/>';
            $workbookRels .= '<Relationship Id="rId'.$n.'" Type="'.self::REL.'/worksheet" Target="worksheets/sheet'.$n.'.xml"/>';
        }
        $next = count($names) + 1;
        $workbookRels .= '<Relationship Id="rId'.$next.'" Type="'.self::REL.'/sharedStrings" Target="sharedStrings.xml"/>';
        if ($macro) {
            $workbookRels .= '<Relationship Id="rId'.($next + 1).'" Type="http://schemas.microsoft.com/office/2006/relationships/vbaProject" Target="vbaProject.bin"/>';
        }

        $entries = [
            '[Content_Types].xml' => $types,
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="'.self::PKG_REL.'"><Relationship Id="rId1" Type="'.self::REL.'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="'.self::MAIN.'" xmlns:r="'.self::REL.'"><sheets>'.$sheetList.'</sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="'.self::PKG_REL.'">'.$workbookRels.'</Relationships>',
            'xl/sharedStrings.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><sst xmlns="'.self::MAIN.'" count="'.count($strings).'" uniqueCount="'.count($strings).'">'
                .implode('', array_map(fn ($s) => '<si><t xml:space="preserve">'.self::esc($s).'</t></si>', array_keys($strings))).'</sst>',
        ];
        foreach ($sheetXml as $n => $xml) {
            $entries["xl/worksheets/sheet{$n}.xml"] = $xml;
        }
        if ($macro) {
            $entries['xl/vbaProject.bin'] = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 64).'Attribute VB_Name = "Synthetic"';
        }

        return self::zip($entries);
    }

    /** A workbook with one sheet, `Data`: the usual import file. @param  list<list<mixed>>  $rows */
    public static function rows(array $rows): string
    {
        return self::bytes(['Data' => $rows]);
    }

    /** An upload of one `Data` sheet, as the browser sends it. @param  list<list<mixed>>  $rows */
    public static function upload(array $rows, string $name = 'impor.xlsx'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::rows($rows));
    }

    /** An upload of any bytes under a name (a legacy `.xls`, a renamed file, a macro workbook). */
    public static function uploadBytes(string $bytes, string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    /** A legacy `.xls`: the OLE2 compound-file signature of the binary Excel format, then padding. */
    public static function legacyXls(): string
    {
        return "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 2040);
    }

    /**
     * A zip with the given entries (name => bytes), stored without a workbook: a `.docx`-like package for the refusal test.
     *
     * @param  array<string, string>  $entries
     */
    public static function zip(array $entries): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The test zip could not be created.');
        }
        foreach ($entries as $name => $bytes) {
            $zip->addFromString($name, $bytes);
        }
        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    /**
     * A valid workbook that unpacks to more than `$megabytes` MB: one extra entry of zeros, which deflates to a few dozen KB (a
     * zip bomb in miniature). The entry is added from a file written in chunks, so the test never holds it in memory.
     *
     * @param  list<list<mixed>>  $rows  the `Data` sheet
     */
    public static function inflated(int $megabytes, array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $filler = tempnam(sys_get_temp_dir(), 'zero');
        file_put_contents($path, self::rows($rows));
        $handle = fopen($filler, 'wb');
        $chunk = str_repeat("\0", 1024 * 1024);
        for ($i = 0; $i < $megabytes; $i++) {
            fwrite($handle, $chunk);
        }
        fclose($handle);

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The test zip could not be opened.');
        }
        $zip->addFile($filler, 'xl/media/padding.bin');
        $zip->setCompressionName('xl/media/padding.bin', ZipArchive::CM_DEFLATE);
        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);
        @unlink($filler);

        return $bytes;
    }

    /**
     * The cell values of every sheet: sheet name => rows, each row padded to the widest row of its sheet with `null`.
     * A formula cell reads as its cached value (`null` when it has none); numbers come back as int or float.
     *
     * @return array<string, list<list<int|float|string|null>>>
     */
    public static function read(string $bytes): array
    {
        $zip = self::open($bytes, $path);
        $out = [];

        try {
            $workbook = self::xpath((string) $zip->getFromName('xl/workbook.xml'));
            $rels = self::xpath((string) $zip->getFromName('xl/_rels/workbook.xml.rels'));
            $shared = [];
            $sst = $zip->getFromName('xl/sharedStrings.xml');
            if ($sst !== false) {
                $sstXml = self::xpath($sst);
                foreach ($sstXml->query('//m:si') as $si) {
                    $text = '';
                    foreach ($sstXml->query('.//m:t', $si) as $t) {
                        if ($t->parentNode->nodeName !== 'rPh') {
                            $text .= $t->textContent;
                        }
                    }
                    $shared[] = $text;
                }
            }

            foreach ($workbook->query('//m:sheets/m:sheet') as $sheet) {
                $id = $sheet->getAttributeNS(self::REL, 'id');
                $target = null;
                foreach ($rels->query('//p:Relationship') as $rel) {
                    if ($rel->getAttribute('Id') === $id) {
                        $target = ltrim($rel->getAttribute('Target'), '/');
                    }
                }
                $part = str_starts_with((string) $target, 'xl/') ? $target : 'xl/'.$target;
                $out[$sheet->getAttribute('name')] = self::cells((string) $zip->getFromName($part), $shared);
            }
        } finally {
            $zip->close();
            @unlink($path);
        }

        return $out;
    }

    /**
     * Every cell of every sheet with its type and number format, for the tests of the files the app writes: sheet name => rows,
     * each row a list of `['t' => 'n'|'s'|'b'|'e'|'f', 'v' => value, 'format' => format code|null]` in cell order. `t` is `n` for
     * a numeric cell (a date is a numeric cell with a date format), `s` for text and `f` for a cell that holds a formula.
     *
     * @return array<string, list<list<array{t: string, v: int|float|string|null, format: string|null}>>>
     */
    public static function typed(string $bytes): array
    {
        $zip = self::open($bytes, $path);
        $out = [];

        try {
            $workbook = self::xpath((string) $zip->getFromName('xl/workbook.xml'));
            $rels = self::xpath((string) $zip->getFromName('xl/_rels/workbook.xml.rels'));
            $shared = [];
            $sst = $zip->getFromName('xl/sharedStrings.xml');
            if ($sst !== false) {
                $sstXml = self::xpath($sst);
                foreach ($sstXml->query('//m:si') as $si) {
                    $text = '';
                    foreach ($sstXml->query('.//m:t', $si) as $t) {
                        $text .= $t->textContent;
                    }
                    $shared[] = $text;
                }
            }
            $formats = self::cellFormats((string) $zip->getFromName('xl/styles.xml'));

            foreach ($workbook->query('//m:sheets/m:sheet') as $sheet) {
                $id = $sheet->getAttributeNS(self::REL, 'id');
                $target = null;
                foreach ($rels->query('//p:Relationship') as $rel) {
                    if ($rel->getAttribute('Id') === $id) {
                        $target = ltrim($rel->getAttribute('Target'), '/');
                    }
                }
                $part = str_starts_with((string) $target, 'xl/') ? $target : 'xl/'.$target;
                $xml = self::xpath((string) $zip->getFromName($part));
                $rows = [];
                $width = 0;
                foreach ($xml->query('//m:sheetData/m:row') as $row) {
                    $cells = [];
                    foreach ($xml->query('m:c', $row) as $cell) {
                        preg_match('/^([A-Z]+)/', $cell->getAttribute('r'), $m);
                        $index = 0;
                        foreach (str_split($m[1]) as $letter) {
                            $index = $index * 26 + (ord($letter) - 64);
                        }
                        $index--;
                        $type = $cell->getAttribute('t');
                        $v = $xml->query('m:v', $cell)->item(0)?->textContent;
                        $inline = '';
                        foreach ($xml->query('m:is//m:t', $cell) as $t) {
                            $inline .= $t->textContent;
                        }
                        $formula = $xml->query('m:f', $cell)->length > 0;
                        $cells[$index] = match (true) {
                            $formula => ['t' => 'f', 'v' => $v, 'format' => null],
                            $type === 's' => ['t' => 's', 'v' => $shared[(int) $v] ?? null, 'format' => null],
                            $type === 'inlineStr' => ['t' => 's', 'v' => $inline, 'format' => null],
                            $type === 'str' => ['t' => 's', 'v' => $v, 'format' => null],
                            $type === 'b' => ['t' => 'b', 'v' => $v === '1' ? 1 : 0, 'format' => null],
                            $type === 'e' => ['t' => 'e', 'v' => $v, 'format' => null],
                            default => ['t' => 'n', 'v' => $v === null || $v === '' ? null : (preg_match('/^-?\d+$/', $v) === 1 ? (int) $v : (float) $v),
                                'format' => $v === null || $v === '' ? null : ($formats[(int) $cell->getAttribute('s')] ?? null)],
                        };
                        $width = max($width, $index + 1);
                    }
                    $rows[] = $cells;
                }
                // A row is padded to the widest row of its sheet with empty numeric cells.
                $rows = array_map(function (array $cells) use ($width) {
                    $padded = [];
                    for ($i = 0; $i < $width; $i++) {
                        $padded[] = $cells[$i] ?? ['t' => 'n', 'v' => null, 'format' => null];
                    }

                    return $padded;
                }, $rows);
                $out[$sheet->getAttribute('name')] = $rows;
            }
        } finally {
            $zip->close();
            @unlink($path);
        }

        return $out;
    }

    /** The number format code of every cell style (`s` attribute) of a `styles.xml`; `null` for General. @return array<int, string|null> */
    private static function cellFormats(string $xml): array
    {
        if ($xml === '') {
            return [];
        }
        $styles = self::xpath($xml);
        $custom = [];
        foreach ($styles->query('//m:numFmts/m:numFmt') as $fmt) {
            $custom[(int) $fmt->getAttribute('numFmtId')] = $fmt->getAttribute('formatCode');
        }
        $builtin = [0 => null, 1 => '0', 2 => '0.00', 3 => '#,##0', 4 => '#,##0.00', 14 => 'mm-dd-yy', 22 => 'm/d/yy h:mm'];
        $out = [];
        foreach ($styles->query('//m:cellXfs/m:xf') as $i => $xf) {
            $id = (int) $xf->getAttribute('numFmtId');
            $out[$i] = $custom[$id] ?? $builtin[$id] ?? "builtin:{$id}";
        }

        return $out;
    }

    /** Whether any sheet of the workbook holds a formula element (`<f>`). */
    public static function hasFormulas(string $bytes): bool
    {
        $zip = self::open($bytes, $path);

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (str_starts_with($name, 'xl/worksheets/') && preg_match('/<f[\s>\/]/', (string) $zip->getFromIndex($i)) === 1) {
                    return true;
                }
            }
        } finally {
            $zip->close();
            @unlink($path);
        }

        return false;
    }

    // ---------- writing ----------

    /**
     * @param  list<list<mixed>>  $rows
     * @param  array<string, int>  $strings  shared string => index, filled while the cells are written
     */
    private static function sheet(array $rows, array &$strings): string
    {
        $xml = '';
        foreach ($rows as $r => $row) {
            $cells = '';
            foreach (array_values($row) as $c => $value) {
                $ref = self::column($c).($r + 1);
                if ($value === null) {
                    continue;
                }
                if (is_array($value) && isset($value['formula'])) {
                    $cached = array_key_exists('cached', $value) ? '<v>'.self::esc((string) $value['cached']).'</v>' : '';
                    $cells .= '<c r="'.$ref.'"><f>'.self::esc((string) $value['formula']).'</f>'.$cached.'</c>';
                } elseif (is_int($value) || is_float($value)) {
                    $cells .= '<c r="'.$ref.'"><v>'.$value.'</v></c>';
                } else {
                    $text = (string) $value;
                    $strings[$text] ??= count($strings);
                    $cells .= '<c r="'.$ref.'" t="s"><v>'.$strings[$text].'</v></c>';
                }
            }
            $xml .= '<row r="'.($r + 1).'">'.$cells.'</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="'.self::MAIN.'"><sheetData>'.$xml.'</sheetData></worksheet>';
    }

    /** `0` → `A`, `25` → `Z`, `26` → `AA`. */
    private static function column(int $index): string
    {
        $letters = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $letters = chr(65 + ($n - 1) % 26).$letters;
        }

        return $letters;
    }

    private static function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    // ---------- reading ----------

    private static function open(string $bytes, ?string &$path): ZipArchive
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            @unlink($path);
            throw new RuntimeException('Not a zip file.');
        }

        return $zip;
    }

    private static function xpath(string $xml): DOMXPath
    {
        $doc = new DOMDocument;
        $doc->loadXML($xml);
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('m', self::MAIN);
        $xpath->registerNamespace('p', self::PKG_REL);

        return $xpath;
    }

    /**
     * @param  list<string>  $shared
     * @return list<list<int|float|string|null>>
     */
    private static function cells(string $xml, array $shared): array
    {
        $sheet = self::xpath($xml);
        $rows = [];
        $width = 0;
        foreach ($sheet->query('//m:sheetData/m:row') as $row) {
            $values = [];
            foreach ($sheet->query('m:c', $row) as $cell) {
                preg_match('/^([A-Z]+)/', $cell->getAttribute('r'), $m);
                $index = 0;
                foreach (str_split($m[1]) as $letter) {
                    $index = $index * 26 + (ord($letter) - 64);
                }
                $index--;
                $type = $cell->getAttribute('t');
                $v = $sheet->query('m:v', $cell)->item(0)?->textContent;
                $values[$index] = match (true) {
                    $type === 's' => $shared[(int) $v] ?? null,
                    $type === 'inlineStr' => (function () use ($sheet, $cell) {
                        $text = '';
                        foreach ($sheet->query('m:is//m:t', $cell) as $t) {
                            $text .= $t->textContent;
                        }

                        return $text;
                    })(),
                    $type === 'str' || $type === 'e' => $v,
                    $type === 'b' => $v === '1' ? 1 : 0,
                    $v === null || $v === '' => null,
                    preg_match('/^-?\d+$/', $v) === 1 => (int) $v,
                    default => (float) $v,
                };
                $width = max($width, $index + 1);
            }
            $rows[] = $values;
        }

        return array_map(function (array $values) use ($width) {
            $padded = [];
            for ($i = 0; $i < $width; $i++) {
                $padded[] = $values[$i] ?? null;
            }

            return $padded;
        }, $rows);
    }
}
