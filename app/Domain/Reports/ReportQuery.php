<?php

namespace App\Domain\Reports;

use App\Domain\Dashboard\Period;
use App\Support\BusinessDate;
use App\Support\CompanyFilter;
use Illuminate\Http\Request;

/**
 * The filters of a report, read from the query string the same way for the screen and for the export, so the file always
 * holds what the screen shows. Every value is checked, never trusted:
 *
 * - `company`: only a company in the user's scope narrows (else the user's stored choice, else every company in scope);
 *   a company outside the scope is ignored, so nothing of it can leak (SC-01);
 * - `tanggal` (receivables): the as-of date, today when missing, invalid or in the future;
 * - `client` (receivables): a client ID;
 * - `periode`, `dari`, `sampai` (sales, project profit): the {@see Period} of Beranda; an invalid custom range falls back to
 *   the default period and carries its error;
 * - `kelompok` (sales): `bulan` (default) or `klien`;
 * - `status` (project profit): `semua` (default), `penawaran`, `berjalan`, `selesai` or `batal`.
 */
final readonly class ReportQuery
{
    public const GROUPS = ['bulan' => 'Per bulan', 'klien' => 'Per klien'];

    /** Project status filter => project statuses. */
    public const STATUSES = [
        'semua' => ['label' => 'Semua status', 'statuses' => null],
        'penawaran' => ['label' => 'Penawaran', 'statuses' => ['quotation']],
        'berjalan' => ['label' => 'Berjalan', 'statuses' => ['active']],
        'selesai' => ['label' => 'Selesai', 'statuses' => ['completed', 'completed_with_note']],
        'batal' => ['label' => 'Batal', 'statuses' => ['cancelled']],
    ];

    /**
     * @param  list<int>  $companyIds  the companies the report reads: the filter's company or every company in scope
     */
    public function __construct(
        public array $companyIds,
        public int $company,
        public string $today,
        public string $asOf,
        public int $client,
        public Period $period,
        public string $group,
        public string $status,
        public int $project = 0,
        public bool $allCompanies = false,
    ) {}

    public static function from(Request $request, ReportKind $kind): self
    {
        $today = BusinessDate::today();
        $text = fn (string $key): ?string => is_string($request->query($key)) ? $request->query($key) : null;

        $asOf = $text('tanggal');
        $asOf = $asOf !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOf) === 1 && checkdate((int) substr($asOf, 5, 2), (int) substr($asOf, 8, 2), (int) substr($asOf, 0, 4))
            && $asOf >= Period::MIN_DATE && $asOf <= $today ? $asOf : $today;
        $client = $text('client') !== null && ctype_digit($text('client')) && strlen($text('client')) < 10 ? (int) $text('client') : 0;
        // Project profit looks at the year so far unless asked otherwise; sales at the month so far, like Beranda.
        $key = $text('periode') ?? ($kind === ReportKind::ProjectProfit ? 'tahun' : null);
        $group = array_key_exists((string) $text('kelompok'), self::GROUPS) ? (string) $text('kelompok') : 'bulan';
        $status = array_key_exists((string) $text('status'), self::STATUSES) ? (string) $text('status') : 'semua';

        $all = $text('company') === 'all';
        $project = $kind === ReportKind::ProjectProfit && preg_match('/^[1-9][0-9]{0,9}$/', (string) $text('project')) ? (int) $text('project') : 0;
        $period = $key === 'semua' ? new Period('semua', Period::MIN_DATE, $today, Period::MIN_DATE, $today)
            : Period::resolve($key, $today, $text('dari'), $text('sampai'));

        return new self(
            $all ? $request->user()->companyIds() : CompanyFilter::ids($request), $all ? 0 : CompanyFilter::explicit($request), $today, $asOf, $client,
            $period, $group, $status, $project, $all,
        );
    }

    /** The filters as the page sends them back to its form. @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'company' => $this->company ?: null,
            'tanggal' => $this->asOf,
            'client' => $this->client ?: null,
            'periode' => $this->period->requested !== null ? 'kustom' : $this->period->key,
            'dari' => $this->period->requested['from'] ?? $this->period->from,
            'sampai' => $this->period->requested['to'] ?? $this->period->to,
            'kelompok' => $this->group,
            'status' => $this->status,
        ];
    }

    /** The query string of the export link: only what the report reads. @return array<string, string|int> */
    public function exportParameters(ReportKind $kind): array
    {
        $parameters = $this->allCompanies ? ['company' => 'all'] : ($this->company > 0 ? ['company' => $this->company] : []);
        if ($kind === ReportKind::ProjectProfit && $this->project) {
            $parameters['project'] = $this->project;
        }
        if ($this->period->key === 'semua' && in_array($kind, [ReportKind::Sales, ReportKind::ProjectProfit], true)) {
            $parameters['periode'] = 'semua';
        }

        return $parameters + match ($kind) {
            ReportKind::Receivables => ['tanggal' => $this->asOf] + ($this->client > 0 ? ['client' => $this->client] : []),
            ReportKind::Sales => ['periode' => 'kustom', 'dari' => $this->period->from, 'sampai' => $this->period->to, 'kelompok' => $this->group],
            ReportKind::ProjectProfit => ['periode' => 'kustom', 'dari' => $this->period->from, 'sampai' => $this->period->to, 'status' => $this->status],
            ReportKind::StockValue => [],
        };
    }
}
