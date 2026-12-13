<?php

namespace App\Domain\Reports;

use App\Enums\Capability;
use App\Models\User;

/**
 * The four reports of S-60 *Laporan* (A-RPT-01, A-RPT-02, A-RPT-03, A-RPT-05) and what each needs:
 *
 * - every report needs `reports.view`;
 * - *Laba proyek* also needs `reports.profit`;
 * - *Nilai stok* also needs `purchases.manage`, because stock values are costs (VR-03).
 *
 * `/reports/{report}` takes the key (`receivables`) or its Indonesian name (`piutang`).
 */
enum ReportKind: string
{
    case Receivables = 'receivables';
    case Sales = 'sales';
    case ProjectProfit = 'project-profit';
    case StockValue = 'stock-value';

    /** The action of the screen, whose label is the page title (contracts/actions.json). */
    public function actionId(): string
    {
        return match ($this) {
            self::Receivables => 'A-RPT-01',
            self::Sales => 'A-RPT-02',
            self::ProjectProfit => 'A-RPT-03',
            self::StockValue => 'A-RPT-05',
        };
    }

    /** The short name of the navigation entry. */
    public function short(): string
    {
        return match ($this) {
            self::Receivables => 'Piutang',
            self::Sales => 'Penjualan & uang masuk',
            self::ProjectProfit => 'Laba proyek',
            self::StockValue => 'Nilai stok',
        };
    }

    /** The Indonesian name: the second way to address the report and the word in the file name. */
    public function fileSlug(): string
    {
        return match ($this) {
            self::Receivables => 'piutang',
            self::Sales => 'penjualan',
            self::ProjectProfit => 'laba-proyek',
            self::StockValue => 'nilai-stok',
        };
    }

    /** The capabilities the report needs, all of them. @return list<Capability> */
    public function capabilities(): array
    {
        return match ($this) {
            self::Receivables, self::Sales => [Capability::ReportsView],
            self::ProjectProfit => [Capability::ReportsView, Capability::ReportsProfit],
            self::StockValue => [Capability::ReportsView, Capability::PurchasesManage],
        };
    }

    public function visibleTo(User $user): bool
    {
        foreach ($this->capabilities() as $capability) {
            if (! $user->hasCapability($capability)) {
                return false;
            }
        }

        return true;
    }

    /** The report for the given filters: one query path for the screen and the export. */
    public function build(ReportQuery $query): Report
    {
        return match ($this) {
            self::Receivables => ReceivablesReport::build($query),
            self::Sales => SalesReport::build($query),
            self::ProjectProfit => ProjectProfitReport::build($query),
            self::StockValue => StockValueReport::build($query),
        };
    }

    /** The report named by its key or its Indonesian name, else null. */
    public static function named(string $name): ?self
    {
        foreach (self::cases() as $kind) {
            if ($name === $kind->value || $name === $kind->fileSlug()) {
                return $kind;
            }
        }

        return null;
    }
}
