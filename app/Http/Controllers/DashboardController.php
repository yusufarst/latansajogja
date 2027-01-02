<?php

namespace App\Http\Controllers;

use App\Domain\Dashboard\Attention;
use App\Domain\Dashboard\Figures;
use App\Domain\Dashboard\Period;
use App\Domain\Dashboard\SetupChecklist;
use App\Domain\Dashboard\WorkQueue;
use App\Domain\Projects\ProjectRegister;
use App\Domain\Projects\ProjectTotals;
use App\Domain\Reports\ReportKind;
use App\Domain\Reports\ReportQuery;
use App\Enums\Capability;
use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use App\Support\ActivityPresenter;
use App\Support\BusinessDate;
use App\Support\CompanyFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S-10 Beranda (A-DASH-01, docs/04 §8.2): each role lands on its own page and never sees the other's. The Owner gets the
 * four figures with their comparisons, *Perlu perhatian*, the projects to follow up, the trend and the setup checklist;
 * Admin Operasional gets the *Pekerjaan* queue and *Proyek berjalan*, with money figures only for `reports.view`. Every
 * number is limited to the companies in the user's scope and the company filter, and comes from the one source of its
 * financial figure (01-PRODUCT §6, {@see Figures}).
 */
class DashboardController extends Controller
{
    /** Rows of the project lists on the page. */
    private const LIST_ROWS = 5;

    private const ACTIVITY_ROWS = 8;

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        // A document visit renders the live workspace through DirectHtml. Its report panel
        // uses the scoped report endpoint. Do not compute the entire Inertia dashboard too.
        if (! $request->inertia()) {
            return Inertia::render('dashboard', ['composition' => $user->isOwner() ? 'owner' : 'admin']);
        }

        $companyIds = CompanyFilter::ids($request);
        $scope = $this->scope($request, $companyIds);

        $data = $user->isOwner()
            ? ['composition' => 'owner', 'scope' => $scope, ...$this->owner($request, $companyIds)]
            : ['composition' => 'admin', 'scope' => $scope, ...$this->admin($user, $companyIds)];
        $data['homePanel'] = Inertia::defer(function () use ($request, $companyIds, $user) {
            $open = WorkQueue::evaluated($companyIds);
            $list = $open->pluck('project')->sortByDesc('updated_at')->take(5)->values()->all();
            $progress = ProjectRegister::progress($list, $user);
            $projects = array_map(fn ($p) => [
                'id' => $p->id, 'title' => $p->title, 'client' => $p->client->name, 'number' => $p->number, 'label' => $p->status->label(),
                'updated' => $p->updated_at?->toISOString(), 'progress' => $progress[$p->id], 'href' => route('projects.documents', $p, false),
            ], $list);
            $profit = null;
            if ($user->isOwner() && ReportKind::ProjectProfit->visibleTo($user)) {
                $report = ReportKind::ProjectProfit->build(ReportQuery::from($request, ReportKind::ProjectProfit));
                $profit = $report->sections[0]->rows;
            }
            $events = $user->isOwner() ? [] : ActivityLog::query()->whereIn('company_id', $companyIds)->whereNotNull('project_id')
                ->orderByDesc('occurred_at')->orderByDesc('id')->limit(4)->get()->map(fn ($entry) => [
                    ...collect(ActivityPresenter::present($entry, $user))->only(['id', 'at', 'user_name', 'label'])->all(),
                    'href' => route('projects.activity', $entry->project_id, false),
                ])->all();

            return [
                'projects' => $projects, 'open' => $open->count(), 'events' => $events, 'profit' => $profit,
                'queue' => WorkQueue::for($user, $companyIds, $open, true),
                'invoices' => DB::table('invoice_balances')->whereIn('company_id', $companyIds)->where('remaining', '>', 0)->count(),
                'ship' => $open->filter(fn ($entry) => in_array($entry['step']->rule, [6, 7], true))->count(),
            ];
        });

        return Inertia::render('dashboard', $data);
    }

    /** @param list<int> $companyIds @return array<string, mixed> */
    private function owner(Request $request, array $companyIds): array
    {
        $today = BusinessDate::today();
        $period = Period::resolve(self::text($request->query('periode')), $today, self::text($request->query('dari')), self::text($request->query('sampai')));

        $open = WorkQueue::evaluated($companyIds);
        $running = Figures::running($companyIds);
        $runningThen = Figures::runningAt($companyIds, $period->startsAt());
        $invoiced = Figures::invoiced($companyIds, $period->from, $period->to);
        $invoicedThen = Figures::invoiced($companyIds, $period->previousFrom, $period->previousTo);
        $collected = Figures::collected($companyIds, $period->from, $period->to);
        $collectedThen = Figures::collected($companyIds, $period->previousFrom, $period->previousTo);
        $receivable = Figures::receivable($companyIds, $today);
        $receivableThen = Figures::receivableAt($companyIds, $period->from);
        $aging = Figures::aging($companyIds, $today);
        $ordered = Figures::ordered($companyIds, $period->startsAt(), $period->endsBefore());
        $purchasing = Figures::purchasing($companyIds, $period->from, $period->to);
        $inventory = Figures::inventory($companyIds);

        $followUp = array_map(fn (array $row) => $this->projectRow($row['project'], $row['step']->text, $row['changed_at'], route('projects.show', $row['project'], false)),
            WorkQueue::running($open, false));
        $stages = WorkQueue::stages($open);
        $hasProjects = Project::query()->whereIn('company_id', $companyIds)->exists();

        return [
            'period' => ['options' => Period::LABELS, 'presets' => Period::PRESETS, 'bounds' => Period::bounds($today), ...$period->toArray()],
            'figures' => [
                'running' => [
                    'count' => array_sum(array_column($running, 'count')), 'value' => array_sum(array_column($running, 'value')),
                    'baseline_count' => array_sum(array_column($runningThen, 'count')), 'baseline_value' => array_sum(array_column($runningThen, 'value')),
                    'href' => route('projects.index', ['status' => 'berjalan'], false),
                ],
                'invoiced' => ['amount' => array_sum($invoiced), 'previous' => array_sum($invoicedThen), 'href' => route('invoices.index', [], false)],
                'collected' => ['amount' => array_sum($collected), 'previous' => array_sum($collectedThen), 'href' => route('invoices.index', [], false)],
                'receivable' => [
                    'amount' => array_sum(array_column($receivable, 'receivable')), 'overdue' => array_sum(array_column($receivable, 'overdue')),
                    'overdue_count' => array_sum(array_column($receivable, 'overdue_count')), 'baseline' => array_sum($receivableThen),
                    'href' => route('invoices.index', ['billing' => 'sudah'], false), 'overdue_href' => route('invoices.index', ['overdue' => 'terlambat'], false),
                ],
            ],
            'series' => [
                'granularity' => $period->granularity(),
                'current' => Figures::series($companyIds, $period->from, $period->to, $period->granularity(), $today),
                'previous' => Figures::series($companyIds, $period->previousFrom, $period->previousTo, $period->granularity(), $today),
            ],
            'aging' => $this->agingRows($aging),
            'orders' => [
                'count' => array_sum(array_column($ordered, 'count')), 'value' => array_sum(array_column($ordered, 'value')),
                'href' => route('projects.index', [], false),
            ],
            'procurement' => [
                'open_count' => array_sum(array_column($purchasing, 'open_count')), 'open_value' => array_sum(array_column($purchasing, 'open_value')),
                'ordered_count' => array_sum(array_column($purchasing, 'ordered_count')), 'ordered_value' => array_sum(array_column($purchasing, 'ordered_value')),
                'href' => route('purchases.index', [], false),
            ],
            'inventory' => [
                'value' => array_sum(array_column($inventory, 'value')), 'on_hand' => array_sum(array_column($inventory, 'on_hand')),
                'negative' => array_sum(array_column($inventory, 'negative')), 'cost_incomplete' => array_sum(array_column($inventory, 'cost_incomplete')),
                'href' => route('stock.index', [], false),
            ],
            'attention' => Attention::lines($companyIds, WorkQueue::blockedByStock($open)),
            'follow_up' => ['count' => count($followUp), 'rows' => array_slice($followUp, 0, self::LIST_ROWS), 'href' => route('projects.index', ['status' => 'berjalan'], false)],
            'chart' => ['year' => Figures::yearOf($today), 'months' => Figures::trend($companyIds, Figures::yearOf($today), $today)],
            'stages' => $this->stageRows($stages),
            'activity' => $this->activity($companyIds),
            'per_company' => count($companyIds) > 1 ? $this->perCompany($companyIds, $running, $invoiced, $collected, $receivable, $ordered, $purchasing, $inventory) : [],
            'checklist' => SetupChecklist::for($companyIds),
            'empty' => ! $hasProjects,
        ];
    }

    /** @param list<int> $companyIds @return array<string, mixed> */
    private function admin(User $user, array $companyIds): array
    {
        $open = WorkQueue::evaluated($companyIds);
        $canSeeMoney = $user->hasCapability(Capability::ReportsView);
        $running = array_map(fn (array $row) => $this->projectRow($row['project'], $row['step']->text, $row['changed_at'], route('projects.show', $row['project'], false)),
            array_slice(WorkQueue::running($open, true), 0, self::LIST_ROWS * 2));
        if ($canSeeMoney && $running !== []) {
            $totals = ProjectTotals::many(array_map(fn (array $r) => $open[$r['id']]['project'], $running));
            $running = array_map(fn (array $r) => $r + ['value' => $totals[$r['id']]->total], $running);
        }
        $money = null;
        if ($canSeeMoney) {
            $receivable = Figures::receivable($companyIds);
            $money = [
                'receivable' => array_sum(array_column($receivable, 'receivable')),
                'overdue' => array_sum(array_column($receivable, 'overdue')),
                'unbilled' => array_sum(array_column(Figures::unbilled($companyIds), 'amount')),
                'href' => route('invoices.index', [], false),
            ];
        }

        return [
            'queue' => WorkQueue::for($user, $companyIds, $open),
            'running' => $running,
            'running_count' => $open->filter(fn ($e) => $e['project']->status->value === 'active')->count(),
            'running_href' => route('projects.index', ['status' => 'berjalan'], false),
            'money' => $money,
            'can_create' => $user->hasCapability(Capability::ProjectsManage)
                && $companyIds !== []
                && Company::query()->whereIn('id', $companyIds)->where('is_active', true)->exists(),
            'empty' => $open->isEmpty() && ! Project::query()->whereIn('company_id', $companyIds)->exists(),
        ];
    }

    /** @return array{id: int, number: string, title: string, client: string, company: string, step: string|null, changed_at: string, href: string} */
    private function projectRow(Project $project, ?string $step, string $changedAt, string $href): array
    {
        return ['id' => $project->id, 'number' => $project->number, 'title' => $project->title, 'client' => $project->client->name,
            'company' => $project->company->code, 'step' => $step, 'changed_at' => $changedAt, 'href' => $href];
    }

    /** @param array<string, int> $stages @return list<array{key: string, label: string, count: int}> */
    private function stageRows(array $stages): array
    {
        $labels = ['items' => 'Barang & Harga', 'order' => 'Penawaran & Pesanan', 'deliveries' => 'Pengiriman', 'billing' => 'Tagihan & Pembayaran',
            'documents' => 'Dokumen proyek', 'completion' => 'Selesai'];
        $rows = [];
        foreach ($labels as $key => $label) {
            $rows[] = ['key' => $key, 'label' => $label, 'count' => $stages[$key] ?? 0];
        }

        return $rows;
    }

    /**
     * The aging buckets of *Piutang* over every company in scope, in a fixed order, so they add up to the strip's *Piutang*.
     *
     * @param  array<int, array<string, array{count: int, amount: int}>>  $aging
     * @return array{buckets: list<array{key: string, label: string, count: int, amount: int, href: string}>, total: int}
     */
    private function agingRows(array $aging): array
    {
        $rows = [];
        foreach (Figures::AGING as $key => $label) {
            $count = 0;
            $amount = 0;
            foreach ($aging as $byBucket) {
                $count += $byBucket[$key]['count'] ?? 0;
                $amount += $byBucket[$key]['amount'] ?? 0;
            }
            $rows[] = ['key' => $key, 'label' => $label, 'count' => $count, 'amount' => $amount,
                'href' => route('invoices.index', $key === 'belum_jatuh_tempo' ? ['billing' => 'sudah'] : ['overdue' => 'terlambat'], false)];
        }

        return ['buckets' => $rows, 'total' => array_sum(array_column($rows, 'amount'))];
    }

    /** A query value as text, or null for anything else (an array from `?dari[]=` is ignored, not an error). */
    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /**
     * The latest entries of the log in the companies in scope.
     *
     * @param  list<int>  $companyIds
     * @return list<array<string, mixed>>
     */
    private function activity(array $companyIds): array
    {
        $entries = ActivityLog::query()->whereIn('company_id', $companyIds)->with('user:id,name')
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit(self::ACTIVITY_ROWS)->get();
        $projects = DB::table('projects')->whereIn('id', $entries->pluck('project_id')->filter()->unique()->values())->pluck('number', 'id');

        return $entries->map(fn (ActivityLog $e) => [
            ...collect(ActivityPresenter::present($e))->only(['id', 'at', 'user_name', 'label', 'reason'])->all(),
            'project_number' => $e->project_id !== null ? ($projects[$e->project_id] ?? null) : null,
            'href' => $e->project_id !== null ? route('projects.activity', $e->project_id, false) : null,
        ])->all();
    }

    /**
     * The per-company table: the same arrays the strip adds up, so the rows sum to the strip.
     *
     * @param  list<int>  $companyIds
     * @param  array<int, array{count: int, value: int}>  $running
     * @param  array<int, int>  $invoiced
     * @param  array<int, int>  $collected
     * @param  array<int, array{receivable: int, overdue: int, overdue_count: int}>  $receivable
     * @param  array<int, array{count: int, value: int}>  $ordered
     * @param  array<int, array{open_count: int, open_value: int, ordered_count: int, ordered_value: int}>  $purchasing
     * @param  array<int, array{value: int, on_hand: int, negative: int, cost_incomplete: int}>  $inventory
     * @return list<array<string, mixed>>
     */
    private function perCompany(array $companyIds, array $running, array $invoiced, array $collected, array $receivable, array $ordered, array $purchasing, array $inventory): array
    {
        return Company::query()->whereIn('id', $companyIds)->orderBy('code')->get(['id', 'code', 'legal_name'])->map(fn (Company $c) => [
            'id' => $c->id, 'code' => $c->code, 'name' => $c->legal_name,
            'running' => $running[$c->id]['count'] ?? 0, 'running_value' => $running[$c->id]['value'] ?? 0,
            'invoiced' => $invoiced[$c->id] ?? 0, 'collected' => $collected[$c->id] ?? 0,
            'receivable' => $receivable[$c->id]['receivable'] ?? 0, 'overdue' => $receivable[$c->id]['overdue'] ?? 0,
            'ordered' => $ordered[$c->id]['count'] ?? 0, 'ordered_value' => $ordered[$c->id]['value'] ?? 0,
            'open_purchases' => $purchasing[$c->id]['open_count'] ?? 0, 'open_purchase_value' => $purchasing[$c->id]['open_value'] ?? 0,
            'stock_value' => $inventory[$c->id]['value'] ?? 0,
            'href' => route('projects.index', ['company' => $c->id, 'status' => 'berjalan'], false),
        ])->all();
    }

    /**
     * The scope line of the page: every company in scope, or the one the filter narrows to.
     *
     * @param  list<int>  $companyIds
     * @return array{all: bool, company: array{id: int, code: string, name: string}|null, count: int}
     */
    private function scope(Request $request, array $companyIds): array
    {
        $count = count($request->user()->companyIds());
        $single = CompanyFilter::effective($request) > 0 ? Company::query()->find($companyIds[0], ['id', 'code', 'legal_name']) : null;

        return ['all' => $single === null, 'count' => $count, 'company' => $single ? ['id' => $single->id, 'code' => $single->code, 'name' => $single->legal_name] : null];
    }
}
