<?php

namespace App\Domain\Dashboard;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * *Perlu perhatian* of the owner's Beranda (A-DASH-01): the lines that need a decision, each from the same source as the
 * list it opens (overdue and unbilled invoices from the invoice figures, blocked deliveries from the next-step rules,
 * counts waiting from the stock counts, products flagged *HPP belum lengkap* from the stock balances). A line with
 * nothing behind it is left out. The line about a missing or failed file backup arrives with the backup runs of S15.
 */
final class Attention
{
    /**
     * @param  list<int>  $companyIds
     * @param  list<Project>  $blocked  Projects with a draft Surat Jalan that stock cannot cover.
     * @return list<array{key: string, text: string, count: int, amount: int|null, href: string}>
     */
    public static function lines(array $companyIds, array $blocked): array
    {
        $receivable = Figures::receivable($companyIds);
        $overdueCount = array_sum(array_column($receivable, 'overdue_count'));
        $overdueAmount = array_sum(array_column($receivable, 'overdue'));
        $unbilled = Figures::unbilled($companyIds);
        $unbilledCount = array_sum(array_column($unbilled, 'count'));
        $unbilledAmount = array_sum(array_column($unbilled, 'amount'));
        $countsWaiting = WorkQueue::countsWaiting($companyIds)->count();
        $incomplete = (int) DB::table('stock_balances')->whereIn('company_id', $companyIds)->where('cost_incomplete', true)->count();

        $lines = [];
        if ($overdueCount > 0) {
            $lines[] = ['key' => 'overdue', 'text' => "{$overdueCount} tagihan terlambat", 'count' => $overdueCount, 'amount' => $overdueAmount,
                'href' => route('invoices.index', ['overdue' => 'terlambat'], false)];
        }
        if ($unbilledCount > 0) {
            $lines[] = ['key' => 'ready_to_bill', 'text' => "{$unbilledCount} tagihan siap ditagihkan", 'count' => $unbilledCount, 'amount' => $unbilledAmount,
                'href' => route('invoices.index', ['billing' => 'belum'], false)];
        }
        if ($blocked !== []) {
            $n = count($blocked);
            $lines[] = ['key' => 'blocked_by_stock', 'text' => "{$n} Surat Jalan tertahan stok", 'count' => $n, 'amount' => null,
                'href' => $n === 1 ? route('projects.deliveries', $blocked[0], false) : route('projects.index', ['status' => 'berjalan'], false)];
        }
        if ($countsWaiting > 0) {
            $lines[] = ['key' => 'counts_waiting', 'text' => "{$countsWaiting} hitung stok menunggu posting", 'count' => $countsWaiting, 'amount' => null,
                'href' => route('stock.counts.index', [], false)];
        }
        if ($incomplete > 0) {
            $lines[] = ['key' => 'cost_incomplete', 'text' => "{$incomplete} barang HPP belum lengkap", 'count' => $incomplete, 'amount' => null,
                'href' => route('stock.index', ['hpp' => 1], false)];
        }

        return $lines;
    }
}
