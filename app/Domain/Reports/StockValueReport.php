<?php

namespace App\Domain\Reports;

use App\Domain\Dashboard\Figures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * *Laporan nilai stok* (A-RPT-05): quantity, average cost and value per product and company, today only, from `stock_balances`
 * (moving average, BR-102). The total is *Nilai stok* of Beranda ({@see Figures::inventory()}: the products on hand), which
 * is not a tax valuation. A balance below zero is listed apart and not added; a balance whose cost is not known is flagged
 * *HPP belum lengkap*. Values are costs, so the report needs `purchases.manage` (VR-03).
 */
final class StockValueReport
{
    public static function build(ReportQuery $query): Report
    {
        $balances = DB::table('stock_balances as sb')->join('products as p', 'p.id', '=', 'sb.product_id')->join('companies as co', 'co.id', '=', 'sb.company_id')
            ->whereIn('sb.company_id', $query->companyIds)->where('sb.quantity', '<>', 0)
            ->orderByRaw('lower(p.name)')->orderBy('p.id')->orderBy('co.code')
            ->get(['p.code', 'p.name', 'p.unit', 'co.code as company', 'sb.quantity', 'sb.value', 'sb.cost_incomplete']);

        $on = [];
        $below = [];
        foreach ($balances as $b) {
            $quantity = BigDecimal::of((string) $b->quantity);
            $row = [
                'code' => $b->code, 'name' => $b->name, 'company' => $b->company, 'quantity' => $quantity->toScale(3)->__toString(), 'unit' => $b->unit,
                'average' => $quantity->isPositive() ? BigDecimal::of((string) $b->value)->dividedBy($quantity, 0, RoundingMode::HalfUp)->toInt() : null,
                'value' => (int) $b->value, 'cost_note' => $b->cost_incomplete ? 'HPP belum lengkap' : '',
            ];
            if ($quantity->isPositive()) {
                $on[] = $row;
            } else {
                $below[] = [...$row, 'average' => null, 'cost_note' => 'Stok minus'];
            }
        }

        $total = array_sum(array_column($on, 'value'));
        $incomplete = count(array_filter($on, fn (array $r) => $r['cost_note'] !== ''));
        $columns = [
            Section::column('name', 'Barang'), Section::column('code', 'Kode'), Section::column('company', 'PT/CV'), Section::column('quantity', 'Jumlah', 'qty'),
            Section::column('unit', 'Satuan'), Section::column('average', 'HPP rata-rata', 'rupiah'), Section::column('value', 'Nilai stok', 'rupiah'),
            Section::column('cost_note', 'Catatan'),
        ];
        $sections = [new Section('stock', 'Nilai stok', $columns, $on, ['value' => $total], 'Belum ada barang dengan stok.')];
        if ($below !== []) {
            $sections[] = new Section('negative', 'Stok minus (tidak dijumlahkan)', $columns, $below, null);
        }

        $filters = ['Per '.Labels::date($query->today)];
        if ($query->company > 0) {
            $filters[] = 'PT/CV '.DB::table('companies')->where('id', $query->company)->value('code');
        }

        return new Report(
            ReportKind::StockValue, __('actions.A-RPT-05.label'), $filters,
            [
                ['key' => 'value', 'label' => 'Nilai stok', 'value' => $total, 'type' => 'rupiah'],
                ['key' => 'products', 'label' => 'Barang dengan stok', 'value' => count($on), 'type' => 'int'],
                ['key' => 'incomplete', 'label' => 'HPP belum lengkap', 'value' => $incomplete, 'type' => 'int'],
            ],
            $sections,
            [
                'Nilai stok memakai harga pokok rata-rata bergerak (BR-102) dan bukan nilai pajak. Laporan ini hanya untuk hari ini dan sama dengan Nilai stok di Beranda.',
                'HPP belum lengkap berarti harga pokok barang itu belum diketahui sehingga nilainya hanya perkiraan.',
            ],
            $query->today,
        );
    }
}
