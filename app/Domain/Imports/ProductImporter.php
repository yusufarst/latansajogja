<?php

namespace App\Domain\Imports;

use App\Models\Product;
use App\Models\ProductBarcode;
use Illuminate\Support\Facades\DB;

/**
 * Products and services (S-53, A-MD-07, BR-107, BR-109, BR-110): a row is matched by `Kode barang` in any case, else, when
 * the code is empty, by name. The rules of the product form hold for every row; see docs/05-FLOWS.md §5.6.
 *
 * Everything the rows need from the database is read in batches (matches, barcode owners, existing barcodes, balances): the
 * number of queries does not grow with the number of rows.
 */
final class ProductImporter extends Importer
{
    private const PRINTABLE = '/^[\x20-\x7E]{1,64}$/';

    private const UNIT_MAX = 32;

    private const SPECIFICATION_MAX = 2000;

    private const PRICE_DIGITS = 12;

    private const BARCODES_MAX = 20;

    public function headers(): array
    {
        return ['Kode barang', 'Nama', 'Jenis', 'Satuan', 'Harga jual', 'Barcode', 'Spesifikasi', 'Lacak stok'];
    }

    public function example(): array
    {
        return [
            'Kode barang' => null, 'Nama' => 'Kertas HVS A4 80 g (contoh)', 'Jenis' => 'Barang', 'Satuan' => 'rim', 'Harga jual' => 52000,
            'Barcode' => '8990000000011; 8990000000028', 'Spesifikasi' => __('imports.example_note'), 'Lacak stok' => 'Ya',
        ];
    }

    public function instructions(): array
    {
        return self::fromLang('products');
    }

    public function plan(array $rows, bool $lock = false): array
    {
        $parsed = array_map(fn (array $row) => $this->parse($row['row'], $row['cells']), $rows);

        // The records the rows name: by code (any case), else by name when the code is empty.
        $present = fn (?string $key) => $key !== null;
        $byCode = $this->byCode(array_filter(array_column($parsed, 'codeKey'), $present), $lock);
        $byName = $this->byName(array_filter(array_map(fn (array $p) => $p['code'] === null ? $p['nameKey'] : null, $parsed), $present), $lock);
        foreach ($parsed as &$p) {
            $p['match'] = null;
            $p['ambiguous'] = false;
            if ($p['codeKey'] !== null) {
                $p['match'] = $byCode[$p['codeKey']] ?? null;
            } elseif ($p['code'] === null && $p['nameKey'] !== null) {
                $found = $byName[$p['nameKey']] ?? [];
                count($found) > 1 ? $p['ambiguous'] = true : $p['match'] = $found[0] ?? null;
            }
        }
        unset($p);

        $facts = $this->facts($parsed);
        $touched = [];
        $newKeys = [];
        $codeRows = [];
        $barcodeRows = [];
        $barcodeRowsLower = [];
        $out = [];

        foreach ($parsed as $p) {
            /** @var Product|null $match */
            $match = $p['match'];
            $r = $p['r'];
            $new = $match === null && ! $p['ambiguous'];
            $reasons = array_values(array_filter([$r['code']]));

            if ($r['name'] !== null) {
                $reasons[] = $r['name'];
            } elseif ($new && $p['name'] === null) {
                $reasons[] = self::required('Nama');
            }
            $r['kind'] !== null && $reasons[] = $r['kind'];
            if ($r['unit'] !== null) {
                $reasons[] = $r['unit'];
            } elseif ($new && $p['unit'] === null) {
                $reasons[] = self::required('Satuan');
            }
            if ($r['price'] !== null) {
                $reasons[] = $r['price'];
            } elseif ($new && $p['price'] === null) {
                $reasons[] = self::required('Harga jual');
            }
            $r['barcodes'] !== null && $reasons[] = $r['barcodes'];
            $r['specification'] !== null && $reasons[] = $r['specification'];
            $r['track'] !== null && $reasons[] = $r['track'];

            // The kind and the stock tracking the product ends up with (BR-109, BR-110).
            $kind = $p['kind'] ?? $match?->kind ?? 'goods';
            $track = $p['track'] ?? ($match !== null ? (bool) $match->track_stock : $kind === 'goods');
            if ($kind === 'service' && $track && $r['kind'] === null && $r['track'] === null) {
                $reasons[] = (string) __('masterdata.track_stock_service');
            } elseif ($match !== null && $match->track_stock && ! $track && isset($facts['balances'][$match->id])) {
                ['quantity' => $quantity, 'company' => $company] = $facts['balances'][$match->id];
                $reasons[] = (string) __('masterdata.track_stock_balance', [
                    'barang' => $match->name, 'jumlah' => rtrim(rtrim(number_format((float) $quantity, 3, ',', '.'), '0'), ','), 'perusahaan' => $company,
                ]);
            }

            $add = [];
            if ($r['barcodes'] === null) {
                $existing = $match !== null ? ($facts['existing'][$match->id] ?? []) : [];
                foreach ($p['barcodes'] as $barcode) {
                    if (in_array($barcode, $existing, true)) {
                        continue;
                    }
                    $lower = mb_strtolower($barcode);
                    $owner = isset($facts['barcodeOwner'][$barcode]) && $facts['barcodeOwner'][$barcode] !== $match?->id
                        ? $facts['barcodeOwner'][$barcode]
                        : (isset($facts['codeOwner'][$lower]) && $facts['codeOwner'][$lower] !== $match?->id ? $facts['codeOwner'][$lower] : null);
                    if ($owner !== null) {
                        $reasons[] = (string) __('masterdata.barcode_taken', ['barang' => $facts['names'][$owner] ?? '']);
                    } elseif (isset($barcodeRows[$barcode]) || isset($codeRows[$lower])) {
                        $reasons[] = self::reason('barcode_in_file', ['kode' => $barcode, 'baris' => $barcodeRows[$barcode] ?? $codeRows[$lower]]);
                    } else {
                        $add[] = $barcode;
                    }
                }
                if (count(array_unique([...$existing, ...$p['barcodes']])) > self::BARCODES_MAX) {
                    $reasons[] = self::reason('barcodes_max');
                }
            }

            // A new code is not another product's barcode (BR-107).
            if ($new && $p['codeKey'] !== null) {
                if (isset($facts['codeIsBarcodeOf'][$p['codeKey']])) {
                    $reasons[] = (string) __('masterdata.code_taken', ['barang' => $facts['names'][$facts['codeIsBarcodeOf'][$p['codeKey']]] ?? '']);
                } elseif (isset($barcodeRowsLower[$p['codeKey']])) {
                    $reasons[] = self::reason('code_in_file', ['kode' => $p['code'], 'baris' => $barcodeRowsLower[$p['codeKey']]]);
                }
            }

            if ($p['ambiguous']) {
                $reasons[] = self::reason('ambiguous', ['jenis' => 'barang', 'halaman' => 'Barang & Jasa']);
            }
            // Two rows of one file never name the same product.
            $claim = $match !== null ? "id:{$match->id}" : ($p['codeKey'] !== null ? "code:{$p['codeKey']}" : ($p['code'] === null && $p['nameKey'] !== null ? "name:{$p['nameKey']}" : null));
            if ($claim !== null && isset($touched[$claim])) {
                $reasons[] = self::reason('same_row', ['baris' => $touched[$claim]]);
            }
            if ($reasons === []) {
                $claim !== null && $touched[$claim] = $p['row'];
                $storedCode = $match?->code ?? ($p['codeKey'] !== null ? $p['code'] : null);
                $storedCode !== null && $codeRows[mb_strtolower($storedCode)] = $p['row'];
                foreach ($add as $barcode) {
                    $barcodeRows[$barcode] = $p['row'];
                    $barcodeRowsLower[mb_strtolower($barcode)] = $p['row'];
                }
            }

            $values = [];
            if ($new && $p['codeKey'] !== null) {
                $values['code'] = $p['code'];
            }
            if ($p['name'] !== null && ($match === null || $p['code'] !== null)) {
                $values['name'] = $p['name'];
            }
            foreach (['kind' => 'kind', 'unit' => 'unit', 'price' => 'default_price', 'specification' => 'specification'] as $field => $attribute) {
                if ($p[$field] !== null) {
                    $values[$attribute] = $p[$field];
                }
            }
            if ($p['track'] !== null || $new) {
                $values['track_stock'] = $track;
            }
            if ($new && $p['kind'] === null) {
                $values['kind'] = 'goods';
            }

            $out[] = self::planned($p['row'], $p['cells'], $values['name'] ?? $match?->name ?? $p['name'] ?? '', $match?->code ?? $p['code'], $reasons, $match, $values, ['barcodes' => $add]);
        }

        return $out;
    }

    public function write(array $planned, int $userId): void
    {
        /** @var Product|null $product */
        $product = $planned['match'];
        $bumped = false;
        if ($product === null) {
            $product = Product::query()->create([...$planned['values'], 'code' => $planned['values']['code'] ?? Product::generateCode(), 'is_active' => true]);
        } else {
            $product->fill($planned['values']);
            if ($bumped = $product->isDirty()) {
                $product->save();
            }
        }
        foreach ($planned['barcodes'] as $barcode) {
            $product->barcodes()->create(['barcode' => $barcode, 'created_by' => $userId]);
        }
        if ($planned['match'] !== null && ! $bumped && $planned['barcodes'] !== []) {
            // A barcode-only change still raises the version, so other open forms see it (as the product form does).
            Product::query()->whereKey($product->id)->update(['version' => DB::raw('version + 1'), 'updated_by' => $userId, 'updated_at' => now()]);
        }
    }

    /**
     * What one row says, before it is compared with the data. `r` holds the reason of each column, in template order.
     *
     * @param  array<string, string|null>  $cells
     * @return array<string, mixed>
     */
    private function parse(int $number, array $cells): array
    {
        $r = array_fill_keys(['code', 'name', 'kind', 'unit', 'price', 'barcodes', 'specification', 'track'], null);
        $p = ['row' => $number, 'cells' => $cells, 'code' => $cells['Kode barang'] ?? null, 'codeKey' => null, 'name' => $cells['Nama'] ?? null, 'nameKey' => null,
            'kind' => null, 'unit' => $cells['Satuan'] ?? null, 'price' => null, 'barcodes' => [], 'specification' => $cells['Spesifikasi'] ?? null, 'track' => null];

        if ($p['code'] !== null) {
            preg_match(self::PRINTABLE, $p['code']) === 1 ? $p['codeKey'] = mb_strtolower($p['code']) : $r['code'] = (string) __('masterdata.code_format');
        }
        if ($p['name'] !== null) {
            mb_strlen($p['name']) > self::NAME_MAX ? $r['name'] = self::tooLong('Nama', self::NAME_MAX) : $p['nameKey'] = self::key($p['name']);
        }
        if (($kind = $cells['Jenis'] ?? null) !== null) {
            // The label of the form (Barang, Jasa) or the stored key (goods, service), in any case.
            $found = array_search(mb_strtolower($kind), array_map('mb_strtolower', Product::KINDS), true);
            if ($found === false && array_key_exists(mb_strtolower($kind), Product::KINDS)) {
                $found = mb_strtolower($kind);
            }
            $found !== false ? $p['kind'] = (string) $found : $r['kind'] = self::reason('kind_unknown', ['daftar' => implode(', ', Product::KINDS)]);
        }
        if ($p['unit'] !== null && mb_strlen($p['unit']) > self::UNIT_MAX) {
            $r['unit'] = self::tooLong('Satuan', self::UNIT_MAX);
        }
        if (($price = $cells['Harga jual'] ?? null) !== null) {
            if (preg_match('/^[0-9]+$/', $price) !== 1) {
                $r['price'] = self::reason('price_format');
            } elseif (strlen(ltrim($price, '0')) > self::PRICE_DIGITS) {
                $r['price'] = self::reason('price_max');
            } else {
                $p['price'] = (int) $price;
            }
        }
        if ($p['specification'] !== null && mb_strlen($p['specification']) > self::SPECIFICATION_MAX) {
            $r['specification'] = self::tooLong('Spesifikasi', self::SPECIFICATION_MAX);
        }
        if (($track = $cells['Lacak stok'] ?? null) !== null) {
            match (mb_strtolower($track)) {
                'ya' => $p['track'] = true,
                'tidak' => $p['track'] = false,
                default => $r['track'] = self::reason('track_format'),
            };
        }
        if (($cell = $cells['Barcode'] ?? null) !== null) {
            $list = [];
            foreach (explode(';', $cell) as $barcode) {
                $barcode = trim($barcode);
                if ($barcode !== '' && ! in_array($barcode, $list, true)) {
                    $list[] = $barcode;
                }
            }
            if (count($list) > self::BARCODES_MAX) {
                $r['barcodes'] = self::reason('barcodes_max');
            } elseif (array_filter($list, fn (string $barcode) => preg_match(self::PRINTABLE, $barcode) !== 1) !== []) {
                $r['barcodes'] = (string) __('masterdata.barcode_format');
            } else {
                $p['barcodes'] = $list;
            }
        }
        $p['r'] = $r;

        return $p;
    }

    /**
     * The facts the rows are compared with, each read in batches: the barcodes of the matched products, who owns the barcodes
     * and codes of the file, which new codes are another product's barcode, the balances of the products that stop tracking
     * stock, and the names of the owners.
     *
     * @param  list<array<string, mixed>>  $parsed
     * @return array{existing: array<int, list<string>>, barcodeOwner: array<string, int>, codeOwner: array<string, int>, codeIsBarcodeOf: array<string, int>, balances: array<int, array{quantity: mixed, company: string}>, names: array<int, string>}
     */
    private function facts(array $parsed): array
    {
        $matched = [];
        $barcodes = [];
        $newCodes = [];
        $untracked = [];
        foreach ($parsed as $p) {
            if ($p['match'] !== null) {
                $matched[$p['match']->id] = true;
                if ($p['match']->track_stock && ($p['track'] === false || $p['kind'] === 'service')) {
                    $untracked[$p['match']->id] = true;
                }
            } elseif ($p['codeKey'] !== null) {
                $newCodes[$p['codeKey']] = true;
            }
            foreach ($p['barcodes'] as $barcode) {
                $barcodes[$barcode] = true;
            }
        }

        $facts = ['existing' => [], 'barcodeOwner' => [], 'codeOwner' => [], 'codeIsBarcodeOf' => [], 'balances' => [], 'names' => []];
        foreach (array_chunk(array_keys($matched), 1000) as $chunk) {
            foreach (ProductBarcode::query()->whereIn('product_id', $chunk)->orderBy('id')->get(['product_id', 'barcode']) as $row) {
                $facts['existing'][$row->product_id][] = $row->barcode;
            }
        }
        foreach (array_chunk(array_map('strval', array_keys($barcodes)), 1000) as $chunk) {
            foreach (ProductBarcode::query()->whereIn('barcode', $chunk)->get(['product_id', 'barcode']) as $row) {
                $facts['barcodeOwner'][$row->barcode] = $row->product_id;
            }
            foreach (Product::query()->whereIn(DB::raw('lower(code)'), array_map('mb_strtolower', $chunk))->get(['id', 'code', 'name']) as $row) {
                $facts['codeOwner'][mb_strtolower($row->code)] = $row->id;
                $facts['names'][$row->id] = $row->name;
            }
        }
        foreach (array_chunk(array_map('strval', array_keys($newCodes)), 1000) as $chunk) {
            foreach (ProductBarcode::query()->whereIn(DB::raw('lower(barcode)'), $chunk)->get(['product_id', 'barcode']) as $row) {
                $facts['codeIsBarcodeOf'][mb_strtolower($row->barcode)] = $row->product_id;
            }
        }
        // The first company by code that still holds stock, as the product form reports it.
        foreach (array_chunk(array_keys($untracked), 1000) as $chunk) {
            $rows = DB::table('stock_balances')->join('companies', 'companies.id', '=', 'stock_balances.company_id')
                ->whereIn('stock_balances.product_id', $chunk)->where('stock_balances.quantity', '<>', 0)
                ->orderBy('companies.code')->get(['stock_balances.product_id', 'stock_balances.quantity', 'companies.legal_name']);
            foreach ($rows as $row) {
                $facts['balances'][$row->product_id] ??= ['quantity' => $row->quantity, 'company' => $row->legal_name];
            }
        }
        $ids = array_unique([...array_values($facts['barcodeOwner']), ...array_values($facts['codeIsBarcodeOf'])]);
        foreach (array_chunk(array_diff($ids, array_keys($facts['names'])), 1000) as $chunk) {
            foreach (Product::query()->whereIn('id', $chunk)->get(['id', 'name']) as $row) {
                $facts['names'][$row->id] = $row->name;
            }
        }

        return $facts;
    }

    /**
     * @param  list<string>  $keys  lower-case codes
     * @return array<string, Product>
     */
    private function byCode(array $keys, bool $lock): array
    {
        $found = [];
        foreach (array_chunk(array_values(array_unique($keys)), 1000) as $chunk) {
            $query = Product::query()->whereIn(DB::raw('lower(code)'), $chunk)->orderBy('id');
            foreach ($lock ? $query->lock('for no key update')->get() : $query->get() as $product) {
                $found[mb_strtolower($product->code)] = $product;
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $keys  name keys
     * @return array<string, list<Product>>
     */
    private function byName(array $keys, bool $lock): array
    {
        $found = [];
        foreach (array_chunk(array_values(array_unique($keys)), 1000) as $chunk) {
            $query = Product::query()->select('*')->selectRaw(self::keySql().' as import_key')
                ->whereIn(DB::raw(self::keySql()), $chunk)->orderBy('id');
            foreach ($lock ? $query->lock('for no key update')->get() : $query->get() as $product) {
                $found[(string) $product->getAttribute('import_key')][] = $product;
            }
        }

        return $found;
    }
}
