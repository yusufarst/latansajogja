<?php

namespace App\Domain\Dashboard;

use App\Backup\BackupHealth;
use App\Models\Project;
use App\Ops\SystemRuns;
use Illuminate\Support\Facades\DB;

/**
 * *Perlu perhatian* of the owner's Beranda (A-DASH-01): the lines that need a decision, each from the same source as the
 * list it opens (overdue and unbilled invoices from the invoice figures, blocked deliveries from the next-step rules,
 * counts waiting from the stock counts, products flagged *HPP belum lengkap* from the stock balances). A line with
 * nothing behind it is left out. The last lines come from `system_runs` (docs/05 §6): a failed or missing backup and the
 * newest failed run of any other task; they are system-wide and open no list (`href` is null).
 */
final class Attention
{
    /** The S20 reasons of {@see BackupHealth} that Beranda shows (docs/05 §6). */
    private const BACKUP_LINES = ['external_copy_old', 'external_copy_never', 'backup_disk_low', 'recovery_attention', 'recovery_awaiting_close'];

    /**
     * @param  list<int>  $companyIds
     * @param  list<Project>  $blocked  Projects with a draft Surat Jalan that stock cannot cover.
     * @return list<array{key: string, text: string, count: int, amount: int|null, href: string|null}>
     */
    public static function lines(array $companyIds, array $blocked): array
    {
        $receivable = Figures::receivable($companyIds);
        // JOGJA-GAP-010: the *Terlambat* total includes the opening receivables, but the line *tagihan terlambat* links to the
        // invoice list, which never shows them: it keeps the invoices, and the opening ones get their own line below.
        $openingOverdueCount = array_sum(array_column($receivable, 'opening_overdue_count'));
        $openingOverdueAmount = array_sum(array_column($receivable, 'opening_overdue'));
        $overdueCount = array_sum(array_column($receivable, 'overdue_count')) - $openingOverdueCount;
        $overdueAmount = array_sum(array_column($receivable, 'overdue')) - $openingOverdueAmount;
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
        if ($openingOverdueCount > 0) {
            $lines[] = ['key' => 'opening_overdue', 'text' => "{$openingOverdueCount} piutang awal terlambat", 'count' => $openingOverdueCount, 'amount' => $openingOverdueAmount,
                'href' => route('opening-receivables.index', ['overdue' => 'terlambat'], false)];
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

        return [...$lines, ...self::operations()];
    }

    /**
     * Lines about the operations tasks (docs/05 §6). A backup is expected only in production, where its absence for
     * 26 hours is itself a line; a task whose newest finished run failed gets one line until a later run succeeds.
     *
     * @return list<array{key: string, text: string, count: int, amount: int|null, href: string|null}>
     */
    private static function operations(): array
    {
        $latest = SystemRuns::latest();
        $hours = (int) config('ops.attention_backup_hours');
        $lines = [];

        if (isset($latest[SystemRuns::BACKUP]) && ! $latest[SystemRuns::BACKUP]->ok) {
            $lines[] = ['key' => 'backup_failed', 'text' => 'Cadangan terakhir gagal', 'count' => 1, 'amount' => null, 'href' => null];
        } elseif (app()->isProduction()) {
            $last = SystemRuns::lastSuccess(SystemRuns::BACKUP);
            if ($last === null || $last->lt(now()->subHours($hours))) {
                $lines[] = ['key' => 'backup_missing', 'text' => "Belum ada cadangan dalam {$hours} jam terakhir", 'count' => 1, 'amount' => null, 'href' => null];
            }
        }

        foreach ([SystemRuns::MIGRATE, SystemRuns::INTEGRITY, SystemRuns::PRUNE, SystemRuns::OFFSITE_COPY] as $task) {
            if (isset($latest[$task]) && ! $latest[$task]->ok) {
                $lines[] = ['key' => "run_failed_{$task}", 'text' => SystemRuns::LABELS[$task].' terakhir gagal', 'count' => 1, 'amount' => null, 'href' => null];
            }
        }

        // S20 (docs/10 §6, §7): an external copy older than 7 days or never confirmed, a low backup disk (all three only in
        // production, where a backup is expected) and a recovery that needs the operator or waits to be closed. The owner acts
        // on S-76, so these lines open it; only the owner's Beranda carries them. The missing key is not a line of its own:
        // it already shows as a failed or missing backup above and as the first reason on S-76.
        foreach (BackupHealth::reasons() as $reason) {
            if (in_array($reason['key'], self::BACKUP_LINES, true) && (! $reason['production_only'] || app()->isProduction())) {
                $lines[] = ['key' => $reason['key'], 'text' => $reason['text'], 'count' => 1, 'amount' => null, 'href' => route('backups.index', [], false)];
            }
        }

        return $lines;
    }
}
