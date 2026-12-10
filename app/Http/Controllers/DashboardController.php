<?php

namespace App\Http\Controllers;

use App\Domain\Dashboard\Attention;
use App\Domain\Dashboard\Figures;
use App\Domain\Dashboard\Period;
use App\Domain\Dashboard\SetupChecklist;
use App\Domain\Dashboard\WorkQueue;
use App\Domain\Projects\ProjectTotals;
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
        $companyIds = CompanyFilter::ids($request);
        $scope = $this->scope($request, $companyIds);

        return Inertia::render('dashboard', $user->isOwner()
            ? ['composition' => 'owner', 'scope' => $scope, ...$this->owner($request, $companyIds)]
            : ['composition' => 'admin', 'scope' => $scope, ...$this->admin($user, $companyIds)]);
    }

    /** @param list<int> $companyIds @return array<string, mixed> */
    private function owner(Request $request, array $companyIds): array
    {
        $today = BusinessDate::today();
        $period = Period::resolve($request->query('periode'), $today);

        $open = WorkQueue::evaluated($companyIds);
        $running = Figures::running($companyIds);
        $runningThen = Figures::runningAt($companyIds, $period->startsAt());
        $invoiced = Figures::invoiced($companyIds, $period->from, $period->to);
        $invoicedThen = Figures::invoiced($companyIds, $period->previousFrom, $period->previousTo);
        $collected = Figures::collected($companyIds, $period->from, $period->to);
        $collectedThen = Figures::collected($companyIds, $period->previousFrom, $period->previousTo);
        $receivable = Figures::receivable($companyIds, $today);
        $receivableThen = Figures::receivableAt($companyIds, $period->from);

        $followUp = array_map(fn (array $row) => $this->projectRow($row['project'], $row['step']->text, $row['changed_at'], route('projects.show', $row['project'], false)),
            WorkQueue::running($open, false));
        $stages = WorkQueue::stages($open);
        $hasProjects = Project::query()->whereIn('company_id', $companyIds)->exists();

        return [
            'period' => ['options' => Period::LABELS, ...$period->toArray()],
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
            'attention' => Attention::lines($companyIds, WorkQueue::blockedByStock($open)),
            'follow_up' => ['count' => count($followUp), 'rows' => array_slice($followUp, 0, self::LIST_ROWS), 'href' => route('projects.index', ['status' => 'berjalan'], false)],
            'chart' => ['year' => Figures::yearOf($today), 'months' => Figures::trend($companyIds, Figures::yearOf($today), $today)],
            'stages' => $this->stageRows($stages),
            'activity' => $this->activity($companyIds),
            'per_company' => count($companyIds) > 1 ? $this->perCompany($companyIds, $running, $invoiced, $collected, $receivable) : [],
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
            'can_create' => $user->hasCapability(Capability::ProjectsManage),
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
     * @return list<array<string, mixed>>
     */
    private function perCompany(array $companyIds, array $running, array $invoiced, array $collected, array $receivable): array
    {
        return Company::query()->whereIn('id', $companyIds)->orderBy('code')->get(['id', 'code', 'legal_name'])->map(fn (Company $c) => [
            'id' => $c->id, 'code' => $c->code, 'name' => $c->legal_name,
            'running' => $running[$c->id]['count'] ?? 0, 'running_value' => $running[$c->id]['value'] ?? 0,
            'invoiced' => $invoiced[$c->id] ?? 0, 'collected' => $collected[$c->id] ?? 0,
            'receivable' => $receivable[$c->id]['receivable'] ?? 0, 'overdue' => $receivable[$c->id]['overdue'] ?? 0,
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
