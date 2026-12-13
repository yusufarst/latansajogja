<?php

namespace App\Http\Controllers;

use App\Domain\Billing\InvoiceBalances;
use App\Domain\Billing\OpeningReceivables;
use App\Enums\Capability;
use App\Models\Client;
use App\Models\CompanyBankAccount;
use App\Models\OpeningReceivable;
use App\Models\Payment;
use App\Models\Project;
use App\Support\Availability;
use App\Support\BusinessDate;
use App\Support\CompanyFilter;
use App\Support\Copy;
use App\Support\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S-77 *Piutang awal* (A-OAR-05) and A-OAR-01 *Catat piutang awal* (BR-76–BR-79): the balances clients still owed before
 * this app. Every route needs `billing.manage`; a record binds only inside the user's company scope (404 outside it). The
 * remaining amount and status come from the `opening_receivable_balances` view, the one reading of Beranda too.
 */
class OpeningReceivableController extends Controller
{
    public const STATUS_FILTERS = ['aktif' => 'Berlaku', 'batal' => 'Dibatalkan', 'semua' => 'Semua status'];

    public const OVERDUE_FILTERS = ['semua' => 'Semua', 'terlambat' => 'Terlambat'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $today = BusinessDate::today();
        $q = trim((string) $request->query('q', ''));
        $status = array_key_exists((string) $request->query('status'), self::STATUS_FILTERS) ? (string) $request->query('status') : 'aktif';
        $overdue = array_key_exists((string) $request->query('overdue'), self::OVERDUE_FILTERS) ? (string) $request->query('overdue') : 'semua';
        $companyId = CompanyFilter::effective($request);
        $clientId = (int) $request->query('client', 0);

        $query = OpeningReceivable::query()->visibleTo($user)
            ->join('clients as c', 'c.id', '=', 'opening_receivables.client_id')
            ->leftJoin('opening_receivable_balances as b', 'b.opening_receivable_id', '=', 'opening_receivables.id')
            ->select('opening_receivables.*', 'b.remaining', 'b.settled', 'b.payment_status')
            ->with(['company:id,code,legal_name', 'client:id,name', 'project:id,number,title']);
        if ($status !== 'semua') {
            $query->where('opening_receivables.status', $status === 'batal' ? 'void' : 'active');
        }
        if ($companyId > 0) {
            $query->where('opening_receivables.company_id', $companyId);
        }
        if ($clientId > 0) {
            $query->where('opening_receivables.client_id', $clientId);
        }
        if ($overdue === 'terlambat') {
            $query->where('opening_receivables.status', 'active')->where('b.remaining', '>', 0)->where('opening_receivables.due_date', '<', $today);
        }
        if ($q !== '') {
            $like = Listing::like($q);
            $query->where(fn (Builder $w) => $w->whereRaw('lower(c.name) like ?', [$like])
                ->orWhereRaw('lower(coalesce(opening_receivables.legacy_reference, \'\')) like ?', [$like])
                ->orWhereRaw('lower(opening_receivables.number) like ?', [$like]));
        }
        // Overdue first, then the oldest due date; records without a due date follow, newest last.
        $query->orderByRaw("case when opening_receivables.status = 'active' and b.remaining > 0 and opening_receivables.due_date < ? then 0 else 1 end", [$today])
            ->orderByRaw('opening_receivables.due_date asc nulls last')->orderByDesc('opening_receivables.id');

        $page = Listing::page($query, $request, fn (OpeningReceivable $r) => $r);
        $summary = $this->summary($user->companyIds(), $companyId, $clientId, $today);
        $projects = Project::query()->visibleTo($user)->where('status', '<>', 'cancelled')->orderByDesc('created_at')->limit(500)
            ->get(['id', 'number', 'title', 'company_id', 'client_id']);

        return Inertia::render('opening-receivables/index', [
            'receivables' => [
                'data' => array_map(fn (OpeningReceivable $r) => self::row($r, $today), $page['data']),
                'meta' => $page['meta'],
            ],
            'filters' => [
                'q' => $q, 'status' => $status, 'overdue' => $overdue,
                'company' => CompanyFilter::explicit($request) ?: null, 'client' => $clientId ?: null,
            ],
            'filterClient' => $clientId > 0 ? Client::query()->whereKey($clientId)->first(['id', 'name']) : null,
            'statuses' => self::STATUS_FILTERS,
            'overdueOptions' => self::OVERDUE_FILTERS,
            'summary' => $summary,
            'projects' => $projects->map(fn (Project $p) => $p->only(['id', 'number', 'title', 'company_id', 'client_id']))->values()->all(),
            'today' => $today,
            'canCreate' => true,
        ]);
    }

    public function show(Request $request, OpeningReceivable $openingReceivable): Response
    {
        $user = $request->user();
        $today = BusinessDate::today();
        $openingReceivable->load(['company:id,code,legal_name', 'client:id,name', 'project:id,number,title', 'collections.bankAccount']);
        $balance = OpeningReceivables::balance($openingReceivable->id);
        $remaining = $balance === null ? 0 : (int) $balance->remaining;
        $active = $openingReceivable->status === 'active';
        $canWriteOff = $user->hasCapability(Capability::ReceivablesWriteoff);
        $collections = $openingReceivable->collections;
        $hasActiveCollection = $collections->contains(fn ($c) => $c->status === 'active');

        return Inertia::render('opening-receivables/show', [
            'receivable' => [
                ...self::row($openingReceivable, $today, $balance),
                'notes' => $openingReceivable->notes,
                'void_reason' => $openingReceivable->void_reason,
                'voided_at' => $openingReceivable->voided_at?->toIso8601String(),
                'created_at' => $openingReceivable->created_at->toIso8601String(),
                'cash_in' => (int) ($balance->cash_in ?? 0),
                'deductions' => (int) ($balance->deductions ?? 0),
                'write_off' => (int) ($balance->write_off ?? 0),
                'settled' => (int) ($balance->settled ?? 0),
                'project' => $openingReceivable->project?->only(['id', 'number', 'title']),
            ],
            'collections' => $collections->map(fn ($c) => [
                'id' => $c->id,
                'received_date' => $c->received_date->toDateString(),
                'cash_amount' => $c->cash_amount,
                'deduction_type' => $c->deduction_type,
                'deduction_label' => $c->deductionLabel(),
                'deduction_amount' => $c->deduction_amount,
                'settled' => $c->settled(),
                'method' => $c->method,
                'method_label' => Payment::METHOD_LABELS[$c->method] ?? $c->method,
                'bank' => $c->bankAccount === null ? null : $c->bankAccount->bank_name.' ••• '.substr($c->bankAccount->account_number, -4),
                'reference' => $c->reference,
                'overpayment_confirmed' => $c->overpayment_confirmed,
                'is_write_off' => $c->isWriteOff(),
                'status' => $c->status,
                'void_reason' => $c->void_reason,
                'voided_at' => $c->voided_at?->toIso8601String(),
                'can_void' => $c->status === 'active' && (! $c->isWriteOff() || $canWriteOff),
            ])->values()->all(),
            'availability' => [
                'A-OAR-02' => $active ? Availability::for('A-OAR-02', true, ! $hasActiveCollection) : Availability::hidden(),
                'A-OAR-03' => $active ? Availability::enabled() : Availability::hidden(),
            ],
            'options' => [
                'methods' => Payment::METHOD_LABELS,
                'deduction_types' => $canWriteOff ? Payment::DEDUCTION_LABELS : array_diff_key(Payment::DEDUCTION_LABELS, ['penghapusan' => true]),
                'banks' => CompanyBankAccount::query()->where('company_id', $openingReceivable->company_id)->where('is_active', true)
                    ->orderByDesc('is_default')->orderBy('id')->get()->map(fn (CompanyBankAccount $b) => [
                        'id' => $b->id, 'company_id' => $b->company_id, 'label' => $b->bank_name.' ••• '.substr($b->account_number, -4), 'is_default' => $b->is_default,
                    ])->values()->all(),
            ],
            'remaining' => $remaining,
            'today' => $today,
        ]);
    }

    /** A-OAR-01. */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'company_id' => ['required', 'integer', 'in:'.implode(',', $user->companyIds() ?: [0])],
            'client_id' => ['required', 'integer'],
            'project_id' => ['nullable', 'integer'],
            'legacy_reference' => ['nullable', 'string', 'max:100'],
            'effective_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999999'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'amount.*' => __('billing.opening_amount'),
            'client_id.*' => __('billing.opening_client_invalid'),
            'company_id.*' => __('billing.opening_company_inactive'),
        ]);
        $legacy = isset($data['legacy_reference']) ? trim($data['legacy_reference']) : '';
        $notes = isset($data['notes']) ? trim($data['notes']) : '';

        [$receivable] = OpeningReceivables::record([
            'client_uuid' => $data['client_uuid'],
            'company_id' => (int) $data['company_id'],
            'client_id' => (int) $data['client_id'],
            'project_id' => isset($data['project_id']) ? (int) $data['project_id'] : null,
            'legacy_reference' => $legacy === '' ? null : $legacy,
            'effective_date' => $data['effective_date'],
            'amount' => (int) $data['amount'],
            'due_date' => $data['due_date'] ?? null,
            'notes' => $notes === '' ? null : $notes,
        ], $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-OAR-01', 'success')]);

        return redirect()->route('opening-receivables.show', $receivable, 303);
    }

    /**
     * The row of the list and the head of the detail, from the balances view (`$balance`) or the joined columns of the list.
     *
     * @return array<string, mixed>
     */
    private static function row(OpeningReceivable $r, string $today, ?object $balance = null): array
    {
        $active = $r->status === 'active';
        $remaining = $balance !== null ? (int) $balance->remaining : (int) ($r->getAttribute('remaining') ?? 0);
        $status = $balance !== null ? (string) $balance->payment_status : $r->getAttribute('payment_status');
        $settled = $balance !== null ? (int) $balance->settled : (int) ($r->getAttribute('settled') ?? 0);

        return [
            'id' => $r->id,
            'number' => $r->number,
            'legacy_reference' => $r->legacy_reference,
            'status' => $r->status,
            'status_label' => $active ? 'Berlaku' : 'Dibatalkan',
            'company' => $r->company->only(['id', 'code', 'legal_name']),
            'client' => $r->client->only(['id', 'name']),
            'project' => $r->project?->only(['id', 'number', 'title']),
            'effective_date' => $r->effective_date->toDateString(),
            'due_date' => $r->due_date?->toDateString(),
            'amount' => $r->amount,
            'settled' => $active ? $settled : 0,
            'remaining' => $active ? $remaining : 0,
            'payment_status' => $active ? $status : null,
            'payment_label' => $active && $status !== null ? (InvoiceBalances::STATUS_LABELS[$status] ?? $status) : null,
            'overdue_days' => $active ? InvoiceBalances::overdueDays($r->due_date?->toDateString(), $remaining, $today) : 0,
            'href' => route('opening-receivables.show', $r, false),
        ];
    }

    /**
     * Piutang awal of the companies in scope: count, the remaining amount and the overdue part (BR-64 as for invoices).
     *
     * @param  list<int>  $scope
     * @return array{count: int, remaining: int, overdue: int}
     */
    private function summary(array $scope, int $companyId, int $clientId, string $today): array
    {
        $row = DB::table('opening_receivable_balances as b')->join('opening_receivables as o', 'o.id', '=', 'b.opening_receivable_id')
            ->whereIn('b.company_id', $companyId > 0 ? [$companyId] : $scope)->where('b.remaining', '>', 0)
            ->when($clientId > 0, fn ($q) => $q->where('b.client_id', $clientId))
            ->selectRaw('count(*) as n, coalesce(sum(b.remaining), 0)::bigint as remaining,
                coalesce(sum(b.remaining) filter (where o.due_date < ?::date), 0)::bigint as overdue', [$today])->first();

        return ['count' => (int) $row->n, 'remaining' => (int) $row->remaining, 'overdue' => (int) $row->overdue];
    }
}
