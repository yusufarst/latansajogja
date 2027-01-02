<?php

namespace App\Domain\Dashboard;

use App\Domain\Billing\BillingFigures;
use App\Domain\Projects\NextStep;
use App\Domain\Projects\NextStepResult;
use App\Domain\Projects\ProjectState;
use App\Domain\Projects\ProjectStateBuilder;
use App\Domain\Projects\StepTargets;
use App\Enums\Capability;
use App\Models\Project;
use App\Models\User;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Admin Operasional *Pekerjaan* queue and the project lists of Beranda (A-DASH-01, A-PRJ-15, docs/05 §3). Every
 * open project is evaluated with the one next-step rule set; a project lands in the group of the rule that matches
 * first, so the queue can never disagree with the project page or the list's *Langkah* column. Two company-level groups
 * come from purchases waiting for goods and from stock counts with differences waiting for posting. A row only links:
 * it never performs a command (a step whose target is a command opens the project instead).
 */
final class WorkQueue
{
    /** Rows shown per group; the rest is behind *Lihat semua*. */
    public const ROWS = 10;

    /** Age in days after which a draft is listed as waiting. */
    public const STALE_DRAFT_DAYS = 3;

    /** Groups in queue order; the first five make the count strip (docs/04 §8.2). */
    public const GROUPS = [
        'overdue' => ['label' => 'Terlambat dibayar', 'short' => 'Terlambat dibayar'],
        'ready_to_bill' => ['label' => 'Siap ditagihkan', 'short' => 'Siap ditagihkan'],
        'documents' => ['label' => 'Dokumen kurang data', 'short' => 'Dokumen'],
        'goods_pending' => ['label' => 'Barang belum diterima', 'short' => 'Barang belum diterima'],
        'unconfirmed' => ['label' => 'Pengiriman belum dikonfirmasi', 'short' => 'Belum dikonfirmasi'],
        'stale_drafts' => ['label' => 'Draf lebih dari 3 hari', 'short' => 'Draf'],
        'counts_waiting' => ['label' => 'Hitung stok menunggu posting', 'short' => 'Hitung stok'],
    ];

    private const STRIP = ['overdue', 'ready_to_bill', 'documents', 'goods_pending', 'unconfirmed'];

    /**
     * The open projects of the companies in scope with the state and next step of each.
     *
     * @param  list<int>  $companyIds
     * @return Collection<int, array{project: Project, state: ProjectState, step: NextStepResult}>
     */
    public static function evaluated(array $companyIds): Collection
    {
        $projects = Project::query()->whereIn('company_id', $companyIds)->whereIn('status', ['quotation', 'active'])
            ->with(['company:id,code', 'client:id,name'])->orderBy('id')->get();
        $states = ProjectStateBuilder::build($projects);

        return $projects->map(fn (Project $p) => ['project' => $p, 'state' => $states[$p->id], 'step' => NextStep::evaluate($states[$p->id])])->keyBy(fn ($e) => $e['project']->id);
    }

    /**
     * The queue of one user: groups with their rows, the count strip and the total.
     *
     * @param  Collection<int, array{project: Project, state: ProjectState, step: NextStepResult}>  $open
     * @param  list<int>  $companyIds
     * @return array{total: int, strip: list<array{key: string, label: string, count: int}>, groups: list<array<string, mixed>>}
     */
    public static function for(User $user, array $companyIds, Collection $open, bool $all = false): array
    {
        $byGroup = array_fill_keys(array_keys(self::GROUPS), []);
        $stale = self::staleDrafts($open->keys()->all());
        foreach ($open as $entry) {
            $key = self::groupOf($entry['step'], $entry['state'], isset($stale[$entry['project']->id]));
            if ($key !== null) {
                $byGroup[$key][] = $entry;
            }
        }
        // Overdue first by days late, then every group by the age of the project's last change (oldest first).
        usort($byGroup['overdue'], fn ($a, $b) => ($b['state']->overdueDays <=> $a['state']->overdueDays) ?: $a['project']->id <=> $b['project']->id);

        // docs/04 §8.2: without `reports.view` the page carries no money, so the amounts are not even read.
        $overdueAmounts = $user->hasCapability(Capability::ReportsView)
            ? self::overdueAmounts(array_map(fn ($e) => $e['project']->id, $byGroup['overdue']), BusinessDate::today())
            : null;
        $groups = [];
        foreach (self::GROUPS as $key => $meta) {
            $rows = match ($key) {
                'goods_pending' => $user->hasCapability(Capability::InventoryManage) ? self::pendingPurchases($companyIds) : [],
                'counts_waiting' => $user->hasCapability(Capability::InventoryManage) ? self::waitingCounts($companyIds, $user) : [],
                default => array_map(fn ($e) => self::projectRow($key, $e, $user, $overdueAmounts, $stale), $byGroup[$key]),
            };
            $groups[] = [
                'key' => $key,
                'label' => $meta['label'],
                'short' => $meta['short'],
                'count' => count($rows),
                'rows' => $all ? $rows : array_slice($rows, 0, self::ROWS),
                'more' => ! $all && count($rows) > self::ROWS ? self::moreLink($key) : null,
            ];
        }

        return [
            'total' => array_sum(array_column($groups, 'count')),
            'strip' => array_values(array_map(fn (array $g) => ['key' => $g['key'], 'label' => $g['short'], 'count' => $g['count']],
                array_filter($groups, fn (array $g) => in_array($g['key'], self::STRIP, true)))),
            'groups' => $groups,
        ];
    }

    /** The group of the rule a project matched first, if it belongs to one (docs/05 §3). */
    public static function groupOf(NextStepResult $step, ProjectState $state, bool $staleDraft): ?string
    {
        return match (true) {
            $step->rule === 13 && ($state->overdueDays ?? 0) > 0 => 'overdue',
            $step->rule === 12 => 'ready_to_bill',
            $step->rule === 11 => 'documents',
            $step->rule === 8 => 'unconfirmed',
            in_array($step->rule, [4, 6, 10], true) && $staleDraft => 'stale_drafts',
            default => null,
        };
    }

    /**
     * Running projects by last change, newest first (the admin's *Proyek berjalan*) or oldest first (the owner's *Proyek
     * perlu tindak lanjut*). The last change is the latest activity entry of the project, else its own update time.
     *
     * @param  Collection<int, array{project: Project, state: ProjectState, step: NextStepResult}>  $open
     * @return list<array{project: Project, step: NextStepResult, changed_at: string}>
     */
    public static function running(Collection $open, bool $newestFirst): array
    {
        $active = $open->filter(fn ($e) => $e['project']->status->value === 'active');
        if ($active->isEmpty()) {
            return [];
        }
        $last = DB::table('activity_log')->whereIn('project_id', $active->keys())->groupBy('project_id')
            ->selectRaw('project_id, max(occurred_at) as at')->pluck('at', 'project_id');
        $rows = $active->map(function ($e) use ($last) {
            $at = $last[$e['project']->id] ?? null;
            $changed = $at !== null ? CarbonImmutable::parse($at) : $e['project']->updated_at->toImmutable();
            $changed = $changed->greaterThan($e['project']->updated_at) ? $changed : $e['project']->updated_at->toImmutable();

            return ['project' => $e['project'], 'step' => $e['step'], 'changed_at' => $changed->toIso8601String()];
        })->values()->all();
        usort($rows, fn ($a, $b) => ($newestFirst ? $b['changed_at'] <=> $a['changed_at'] : $a['changed_at'] <=> $b['changed_at']) ?: $a['project']->id <=> $b['project']->id);

        return $rows;
    }

    /**
     * The first project whose draft Surat Jalan cannot issue from stock (rule 6, *tertahan stok*).
     *
     * @param  Collection<int, array{project: Project, state: ProjectState, step: NextStepResult}>  $open
     * @return list<Project>
     */
    public static function blockedByStock(Collection $open): array
    {
        return $open->filter(fn ($e) => $e['step']->rule === 6 && $e['state']->shortItem !== null)->map(fn ($e) => $e['project'])->values()->all();
    }

    /**
     * Open projects per stage of their current next step (*Tahap proyek*).
     *
     * @param  Collection<int, array{project: Project, state: ProjectState, step: NextStepResult}>  $open
     * @return array<string, int>
     */
    public static function stages(Collection $open): array
    {
        $counts = [];
        foreach ($open as $entry) {
            $counts[$entry['step']->stage] = ($counts[$entry['step']->stage] ?? 0) + 1;
        }

        return $counts;
    }

    /** @param list<int> $projectIds @return array<int, true> Projects with a draft document older than three days. */
    private static function staleDrafts(array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }
        $before = CarbonImmutable::now()->subDays(self::STALE_DRAFT_DAYS)->toIso8601String();

        return DB::table('documents')->whereIn('project_id', $projectIds)->where('status', 'draft')->where('revision', 0)->where('type', '<>', 'PO')
            ->where('created_at', '<', $before)->distinct()->pluck('project_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    /** @param list<int> $projectIds @return array<int, int> Σ remaining of the overdue billed invoices per project. */
    private static function overdueAmounts(array $projectIds, string $today): array
    {
        if ($projectIds === []) {
            return [];
        }

        return DB::table('invoices as i')->join('invoice_balances as b', 'b.invoice_id', '=', 'i.id')
            ->whereIn('i.project_id', $projectIds)->where('i.status', 'final')->whereNotNull('i.billed_date')->where('b.remaining', '>', 0)
            ->where('i.due_date', '<', $today)->groupBy('i.project_id')->selectRaw('i.project_id, sum(b.remaining)::bigint as amount')
            ->pluck('amount', 'project_id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * @param  array{project: Project, state: ProjectState, step: NextStepResult}  $entry
     * @param  array<int, int>|null  $overdueAmounts  Null for a user without `reports.view`.
     * @param  array<int, true>  $stale
     * @return array<string, mixed>
     */
    private static function projectRow(string $group, array $entry, User $user, ?array $overdueAmounts, array $stale): array
    {
        /** @var Project $project */
        $project = $entry['project'];
        $presented = StepTargets::present($entry['step'], $project, $user);
        $button = $presented['button'];
        // A step whose target is a command (a POST) is never run from a row: the row opens the project.
        $button = $button !== null && ($button['method'] ?? 'get') === 'get' ? ['label' => $button['label'], 'href' => $button['href']] : null;
        $detail = match ($group) {
            'overdue' => ($overdueAmounts === null ? '' : 'Rp '.BillingFigures::plain($overdueAmounts[$project->id] ?? 0).' · ')
                .'lewat '.($entry['state']->overdueDays ?? 0).' hari',
            default => $project->title,
        };

        return [
            'key' => "project-{$project->id}",
            'project_id' => $project->id,
            'title' => $project->number.' · '.$project->client->name,
            'detail' => $detail,
            'step' => $entry['step']->text,
            'button' => $button,
            'href' => $button['href'] ?? route('projects.show', $project, false),
        ];
    }

    /**
     * *Barang belum diterima*: purchases ordered or partly received with lines left to receive, the oldest order first
     * (A-PUR-04). The button opens the receipt form with the purchase loaded.
     *
     * @param  list<int>  $companyIds
     * @return list<array<string, mixed>>
     */
    private static function pendingPurchases(array $companyIds): array
    {
        $received = DB::table('stock_record_lines as l')->join('stock_records as r', 'r.id', '=', 'l.stock_record_id')
            ->where('r.type', 'receipt')->where('r.status', 'posted')->whereNotNull('r.purchase_id')
            ->groupBy('l.purchase_line_id')->selectRaw('l.purchase_line_id, sum(l.quantity) as quantity');
        $rows = DB::table('purchases as p')->join('suppliers as s', 's.id', '=', 'p.supplier_id')->join('companies as c', 'c.id', '=', 'p.company_id')
            ->join('purchase_lines as pl', 'pl.purchase_id', '=', 'p.id')->leftJoinSub($received, 'rc', 'rc.purchase_line_id', '=', 'pl.id')
            ->whereIn('p.company_id', $companyIds)->whereIn('p.status', ['ordered', 'partially_received'])
            ->groupBy('p.id', 's.name', 'c.code')->havingRaw('count(*) filter (where pl.quantity > coalesce(rc.quantity, 0)) > 0')
            ->orderBy('p.order_date')->orderBy('p.id')
            ->selectRaw('p.id, s.name as supplier, c.code, p.order_date, count(*) filter (where pl.quantity > coalesce(rc.quantity, 0)) as lines')
            ->get();

        return $rows->map(fn ($r) => [
            'key' => "purchase-{$r->id}",
            'project_id' => null,
            'title' => $r->supplier.' · '.$r->lines.' baris · '.$r->code,
            'detail' => 'Dipesan '.CarbonImmutable::parse($r->order_date)->format('d-m-Y'),
            'step' => 'Terima barang',
            'button' => ['label' => 'Terima barang', 'href' => route('stock.receipts.create', ['purchase' => $r->id], false)],
            'href' => route('stock.receipts.create', ['purchase' => $r->id], false),
        ])->all();
    }

    /**
     * Counts still open with at least one counted line that differs from the system quantity at the moment it was
     * counted: they wait for the review and the posting of S-47, oldest first.
     *
     * @param  list<int>  $companyIds
     * @return Collection<int, object{id: int, code: string, record_date: string, differences: int}>
     */
    public static function countsWaiting(array $companyIds): Collection
    {
        return DB::table('stock_records as r')->join('companies as c', 'c.id', '=', 'r.company_id')
            ->join('stock_record_lines as l', 'l.stock_record_id', '=', 'r.id')
            ->whereIn('r.company_id', $companyIds)->where('r.type', 'count')->where('r.status', 'draft')
            ->whereNotNull('l.counted_quantity')->whereColumn('l.counted_quantity', '<>', 'l.system_quantity')
            ->groupBy('r.id', 'c.code')->orderBy('r.record_date')->orderBy('r.id')
            ->selectRaw('r.id, c.code, r.record_date, count(*) as differences')->get();
    }

    /**
     * *Hitung stok menunggu posting* rows. The button names the review of S-47; posting itself needs `inventory.adjust`.
     *
     * @param  list<int>  $companyIds
     * @return list<array<string, mixed>>
     */
    private static function waitingCounts(array $companyIds, User $user): array
    {
        $canPost = $user->hasCapability(Capability::InventoryAdjust);

        return self::countsWaiting($companyIds)->map(fn ($r) => [
            'key' => "count-{$r->id}",
            'project_id' => null,
            'title' => 'Hitung stok · '.$r->code.' · '.CarbonImmutable::parse($r->record_date)->format('d-m-Y'),
            'detail' => $r->differences.' selisih',
            'step' => $canPost ? 'Posting hasil hitung' : 'Tinjau selisih',
            'button' => ['label' => $canPost ? 'Tinjau dan posting' : 'Tinjau selisih', 'href' => route('stock.counts.review', $r->id, false)],
            'href' => route('stock.counts.review', $r->id, false),
        ])->all();
    }

    /** @return array{label: string, href: string} */
    private static function moreLink(string $group): array
    {
        return match ($group) {
            'overdue' => ['label' => 'Lihat semua tagihan terlambat', 'href' => route('invoices.index', ['overdue' => 'terlambat'], false)],
            'ready_to_bill' => ['label' => 'Lihat semua tagihan belum ditagihkan', 'href' => route('invoices.index', ['billing' => 'belum'], false)],
            'goods_pending' => ['label' => 'Lihat semua pembelian', 'href' => route('purchases.index', [], false)],
            'counts_waiting' => ['label' => 'Lihat semua hitung stok', 'href' => route('stock.counts.index', [], false)],
            default => ['label' => 'Lihat semua proyek', 'href' => route('projects.index', ['status' => 'berjalan'], false)],
        };
    }
}
