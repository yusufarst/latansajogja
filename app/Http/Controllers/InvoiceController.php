<?php

namespace App\Http\Controllers;

use App\Domain\Billing\InvoiceBalances;
use App\Domain\Billing\InvoiceDocuments;
use App\Domain\Billing\InvoiceWriter;
use App\Enums\Capability;
use App\Models\Client;
use App\Models\Company;
use App\Models\CompanyBankAccount;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Project;
use App\Support\Availability;
use App\Support\BusinessDate;
use App\Support\CompanyFilter;
use App\Support\Copy;
use App\Support\Listing;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Invoices: the list S-40 *Daftar tagihan* (A-INV-06) and the draft actions of S-26 (A-INV-01, A-INV-02, A-INV-03). The
 * work is done by {@see InvoiceWriter} under the project lock. A new draft opens its Invoice or Nota in the editor; a
 * save or a delete returns to the stage.
 */
class InvoiceController extends Controller
{
    public const BILLING_FILTERS = ['semua' => 'Semua tagihan', 'draf' => 'Draf', 'belum' => 'Belum ditagihkan', 'sudah' => 'Ditagihkan', 'batal' => 'Batal'];

    public const PAYMENT_FILTERS = ['semua' => 'Semua pembayaran', 'belum_dibayar' => 'Belum dibayar', 'sebagian' => 'Dibayar sebagian', 'lunas' => 'Lunas', 'lebih_bayar' => 'Lebih bayar'];

    /** Overdue buckets by days past the due date (BR-64): `terlambat` is any, the others are ageing ranges. */
    public const OVERDUE_FILTERS = ['semua' => 'Semua jatuh tempo', 'belum' => 'Belum jatuh tempo', 'terlambat' => 'Terlambat', '1-30' => 'Terlambat 1–30 hari', '31-60' => 'Terlambat 31–60 hari', '61-90' => 'Terlambat 61–90 hari', '90+' => 'Terlambat lebih dari 90 hari'];

    private const PAYMENT_STATUS = ['belum_dibayar' => 'unpaid', 'sebagian' => 'partial', 'lunas' => 'paid', 'lebih_bayar' => 'overpaid'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $today = BusinessDate::today();
        $q = trim((string) $request->query('q', ''));
        $billing = array_key_exists((string) $request->query('billing'), self::BILLING_FILTERS) ? (string) $request->query('billing') : 'semua';
        $payment = array_key_exists((string) $request->query('payment'), self::PAYMENT_FILTERS) ? (string) $request->query('payment') : 'semua';
        $overdue = array_key_exists((string) $request->query('overdue'), self::OVERDUE_FILTERS) ? (string) $request->query('overdue') : 'semua';
        $companyId = CompanyFilter::effective($request);
        $clientId = (int) $request->query('client', 0);

        $base = fn (): Builder => $this->base($user, $companyId, $clientId, $q);
        $query = $base()->select('invoices.*', 'b.cash_in', 'b.deductions', 'b.write_off', 'b.settled', 'b.remaining', 'b.payment_status');
        $this->filterBilling($query, $billing);
        if ($payment !== 'semua') {
            $query->where('b.payment_status', self::PAYMENT_STATUS[$payment]);
        }
        $this->filterOverdue($query, $overdue, $today);
        $query->orderByRaw("case when invoices.status = 'final' and invoices.billed_date is not null and b.remaining > 0 and invoices.due_date < ? then 0 else 1 end", [$today])
            ->orderByRaw('invoices.due_date asc nulls last')->orderByDesc('invoices.id');

        $page = Listing::page($query, $request, fn (Invoice $i) => $i);
        $ids = array_map(fn (Invoice $i) => $i->id, $page['data']);
        $numbers = $this->numbers($ids);
        $manage = $user->hasCapability(Capability::BillingManage);
        $companies = Company::query()->visibleTo($user)->get(['id', 'code', 'legal_name'])->keyBy('id');
        $projects = Project::query()->whereIn('id', array_map(fn (Invoice $i) => $i->project_id, $page['data']))->with('client:id,name')->get(['id', 'number', 'title', 'client_id'])->keyBy('id');

        return Inertia::render('invoices/index', [
            'invoices' => [
                'data' => array_map(function (Invoice $i) use ($numbers, $companies, $projects, $manage, $today) {
                    $final = $i->status === 'final';
                    $remaining = $final ? (int) $i->getAttribute('remaining') : (int) $i->total;
                    $status = $final ? (string) $i->getAttribute('payment_status') : null;
                    $project = $projects[$i->project_id];

                    return [
                        'id' => $i->id,
                        'number' => $numbers[$i->id] ?? null,
                        'label' => $i->label(),
                        'layout_label' => Invoice::LAYOUT_LABELS[$i->layout] ?? $i->layout,
                        'status' => $i->status,
                        'billing_label' => $i->billingLabel(),
                        'company' => $companies[$i->company_id]?->only(['id', 'code', 'legal_name']),
                        'project' => ['id' => $project->id, 'number' => $project->number, 'title' => $project->title],
                        'client' => $project->client->name,
                        'billed_date' => $i->billed_date?->toDateString(),
                        'due_date' => $i->due_date?->toDateString(),
                        'total' => (int) $i->total,
                        // JOGJA-GAP-007: the NSFP, or null with needs_tax_invoice for a final invoice with PPN.
                        'tax_invoice_number' => $i->tax_invoice_number,
                        'needs_tax_invoice' => $final && (int) $i->ppn > 0,
                        'settled' => $final ? (int) $i->getAttribute('settled') : 0,
                        'remaining' => $remaining,
                        'payment_status' => $status,
                        'payment_label' => $status === null ? null : (InvoiceBalances::STATUS_LABELS[$status] ?? $status),
                        'overdue_days' => $final ? InvoiceBalances::overdueDays($i->due_date?->toDateString(), $remaining, $today) : 0,
                        'href' => route('projects.billing', $project, false),
                        'pay' => Availability::for('A-PAY-01', $manage && $final)->jsonSerialize(),
                        'bank_company_id' => $i->company_id,
                    ];
                }, $page['data']),
                'meta' => $page['meta'],
            ],
            'filters' => [
                'q' => $q, 'billing' => $billing, 'payment' => $payment, 'overdue' => $overdue,
                'company' => CompanyFilter::explicit($request) ?: null, 'client' => $clientId ?: null,
            ],
            'filterClient' => $clientId > 0 ? Client::query()->whereKey($clientId)->first(['id', 'name']) : null,
            'billingOptions' => self::BILLING_FILTERS,
            'paymentOptions' => self::PAYMENT_FILTERS,
            'overdueOptions' => self::OVERDUE_FILTERS,
            'ageing' => $this->ageing($base, $today, fn (): array => $this->openingAgeing($user, $companyId, $clientId, $q, $today)),
            'today' => $today,
            'payment' => [
                'methods' => Payment::METHOD_LABELS,
                'deduction_types' => array_diff_key(Payment::DEDUCTION_LABELS, ['penghapusan' => true]),
                'banks' => CompanyBankAccount::query()->whereIn('company_id', $user->companyIds())->where('is_active', true)
                    ->orderByDesc('is_default')->orderBy('id')->get()->map(fn (CompanyBankAccount $b) => [
                        'id' => $b->id, 'company_id' => $b->company_id, 'label' => $b->bank_name.' ••• '.substr($b->account_number, -4), 'is_default' => $b->is_default,
                    ])->values()->all(),
            ],
        ]);
    }

    /** A-INV-01. */
    public function store(Request $request, Project $project): RedirectResponse
    {
        $data = $this->validated($request) + $request->validate(['client_uuid' => ['required', 'uuid']]);
        [$invoice, $created, $warning] = InvoiceWriter::create($project, $data, $request->user());
        $document = InvoiceDocuments::invoiceDocument($invoice);

        Inertia::flash('toast', [
            'type' => $warning !== null ? 'warning' : 'success',
            'message' => trim(Copy::action('A-INV-01', 'success').' '.($warning ?? '')),
        ]);

        return $document !== null
            ? redirect()->route('documents.show', $document, 303)
            : redirect()->route('projects.billing', $project, 303);
    }

    /** A-INV-02. */
    public function update(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $this->validated($request) + $request->validate(['version' => ['required', 'integer']]);
        [$saved, $warning] = InvoiceWriter::update($invoice, $data, $request->user());

        Inertia::flash('toast', [
            'type' => $warning !== null ? 'warning' : 'success',
            'message' => trim(Copy::action('A-INV-02', 'success').' '.($warning ?? '')),
        ]);

        return redirect()->route('projects.billing', $saved->project_id, 303);
    }

    /** A-INV-03. */
    public function destroy(Request $request, Invoice $invoice): RedirectResponse
    {
        $projectId = $invoice->project_id;
        InvoiceWriter::destroy($invoice, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-INV-03', 'success')]);

        return redirect()->route('projects.billing', $projectId, 303);
    }

    /**
     * The shared validation of A-INV-01 and A-INV-02 (the kind rules need the project lock and are checked there).
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Invoice::KIND_LABELS))],
            'layout' => ['required', Rule::in(array_keys(Invoice::LAYOUT_LABELS))],
            'bank_account_id' => ['nullable', 'integer'],
            'termin_percent' => ['nullable', 'regex:/^\d{1,3}([.,]\d{1,2})?$/'],
            'termin_amount' => ['nullable', 'integer', 'min:1', 'max:999999999999999'],
            'delivery_ids' => ['nullable', 'array', 'max:200'],
            'delivery_ids.*' => ['integer', 'distinct'],
        ], ['termin_percent.regex' => __('billing.termin_percent_range'), 'termin_amount.*' => __('billing.termin_amount_min')]);

        return [
            'kind' => $data['kind'],
            'layout' => $data['layout'],
            'bank_account_id' => isset($data['bank_account_id']) ? (int) $data['bank_account_id'] : null,
            'termin_percent' => $data['kind'] === 'termin' ? ($data['termin_percent'] ?? null) : null,
            'termin_amount' => $data['kind'] === 'termin' ? ($data['termin_amount'] ?? null) : null,
            'delivery_ids' => $data['kind'] === 'per_delivery' ? array_map('intval', $data['delivery_ids'] ?? []) : [],
        ];
    }

    /** The scoped invoice query of the list: the user's companies, the company and client filters and the search. */
    private function base($user, int $companyId, int $clientId, string $q): Builder
    {
        $query = Invoice::query()->visibleTo($user)
            ->join('projects as p', 'p.id', '=', 'invoices.project_id')
            ->join('clients as c', 'c.id', '=', 'p.client_id')
            ->leftJoin('invoice_balances as b', 'b.invoice_id', '=', 'invoices.id');
        if ($companyId > 0) {
            $query->where('invoices.company_id', $companyId);
        }
        if ($clientId > 0) {
            $query->where('p.client_id', $clientId);
        }
        if ($q !== '') {
            $like = Listing::like($q);
            $query->where(fn (Builder $w) => $w->whereRaw('lower(c.name) like ?', [$like])
                ->orWhereRaw('lower(p.number) like ?', [$like])->orWhereRaw('lower(p.title) like ?', [$like])
                ->orWhereExists(fn ($d) => $d->select(DB::raw(1))->from('documents as d')->whereColumn('d.source_id', 'invoices.id')
                    ->where('d.source_type', 'invoice')->whereIn('d.type', ['INV', 'NOTA'])->whereRaw('lower(d.number) like ?', [$like])));
        }

        return $query;
    }

    private function filterBilling(Builder $query, string $billing): void
    {
        match ($billing) {
            'draf' => $query->where('invoices.status', 'draft'),
            'belum' => $query->where('invoices.status', 'final')->whereNull('invoices.billed_date'),
            'sudah' => $query->where('invoices.status', 'final')->whereNotNull('invoices.billed_date'),
            'batal' => $query->where('invoices.status', 'void'),
            default => null,
        };
    }

    /** BR-64: days past the due date of a billed invoice that still has a remaining amount. */
    private function filterOverdue(Builder $query, string $overdue, string $today): void
    {
        if ($overdue === 'semua') {
            return;
        }
        $query->where('invoices.status', 'final')->whereNotNull('invoices.billed_date')->where('b.remaining', '>', 0);
        $days = DB::raw("(date '{$today}' - invoices.due_date)");
        match ($overdue) {
            'belum' => $query->where(fn (Builder $w) => $w->whereNull('invoices.due_date')->orWhere('invoices.due_date', '>=', $today)),
            'terlambat' => $query->where('invoices.due_date', '<', $today),
            '1-30' => $query->whereBetween($days, [1, 30]),
            '31-60' => $query->whereBetween($days, [31, 60]),
            '61-90' => $query->whereBetween($days, [61, 90]),
            default => $query->whereRaw("(date '{$today}' - invoices.due_date) > 90"),
        };
    }

    /**
     * *Piutang* by ageing (01-PRODUCT §6): the remaining amount of billed final invoices and of active opening receivables
     * (JOGJA-GAP-010, BR-76) in the user's scope, in buckets that add up to the total. `opening` is the opening part, which
     * the list rows never show (they link to S-77). Narrowed by company, client and search, never by the status filters.
     *
     * @param  callable(): Builder  $base
     * @param  callable(): array{piutang: int, current: int, d30: int, d60: int, d90: int, d90plus: int}  $opening
     * @return array<string, mixed>
     */
    private function ageing(callable $base, string $today, callable $opening): array
    {
        $row = $base()->where('invoices.status', 'final')->whereNotNull('invoices.billed_date')->where('b.remaining', '>', 0)
            ->selectRaw("coalesce(sum(b.remaining), 0) as piutang,
                coalesce(sum(b.remaining) filter (where invoices.due_date is null or invoices.due_date >= date '{$today}'), 0) as current,
                coalesce(sum(b.remaining) filter (where (date '{$today}' - invoices.due_date) between 1 and 30), 0) as d30,
                coalesce(sum(b.remaining) filter (where (date '{$today}' - invoices.due_date) between 31 and 60), 0) as d60,
                coalesce(sum(b.remaining) filter (where (date '{$today}' - invoices.due_date) between 61 and 90), 0) as d90,
                coalesce(sum(b.remaining) filter (where (date '{$today}' - invoices.due_date) > 90), 0) as d90plus")
            ->toBase()->first();
        $unbilled = (int) $base()->where('invoices.status', 'final')->whereNull('invoices.billed_date')->toBase()->sum('invoices.total');
        $o = $opening();

        return [
            'piutang' => (int) $row->piutang + $o['piutang'],
            'overdue' => (int) $row->d30 + (int) $row->d60 + (int) $row->d90 + (int) $row->d90plus + $o['d30'] + $o['d60'] + $o['d90'] + $o['d90plus'],
            'opening' => $o['piutang'],
            'unbilled' => $unbilled,
            'buckets' => [
                ['key' => 'belum', 'label' => 'Belum jatuh tempo', 'amount' => (int) $row->current + $o['current']],
                ['key' => '1-30', 'label' => '1–30 hari', 'amount' => (int) $row->d30 + $o['d30']],
                ['key' => '31-60', 'label' => '31–60 hari', 'amount' => (int) $row->d60 + $o['d60']],
                ['key' => '61-90', 'label' => '61–90 hari', 'amount' => (int) $row->d90 + $o['d90']],
                ['key' => '90+', 'label' => 'Lebih dari 90 hari', 'amount' => (int) $row->d90plus + $o['d90plus']],
            ],
        ];
    }

    /**
     * The remaining amount of active opening receivables by age, narrowed like the invoices (company, client, search by client,
     * legacy reference or number). A record without a due date is not yet due.
     *
     * @return array{piutang: int, current: int, d30: int, d60: int, d90: int, d90plus: int}
     */
    private function openingAgeing($user, int $companyId, int $clientId, string $q, string $today): array
    {
        $query = DB::table('opening_receivable_balances as b')->join('opening_receivables as o', 'o.id', '=', 'b.opening_receivable_id')
            ->join('clients as c', 'c.id', '=', 'o.client_id')
            ->whereIn('b.company_id', $user->companyIds())->where('b.remaining', '>', 0);
        if ($companyId > 0) {
            $query->where('b.company_id', $companyId);
        }
        if ($clientId > 0) {
            $query->where('b.client_id', $clientId);
        }
        if ($q !== '') {
            $like = Listing::like($q);
            $query->where(fn ($w) => $w->whereRaw('lower(c.name) like ?', [$like])
                ->orWhereRaw("lower(coalesce(o.legacy_reference, '')) like ?", [$like])->orWhereRaw('lower(o.number) like ?', [$like]));
        }
        $row = $query->selectRaw("coalesce(sum(b.remaining), 0) as piutang,
                coalesce(sum(b.remaining) filter (where b.due_date is null or b.due_date >= date '{$today}'), 0) as current,
                coalesce(sum(b.remaining) filter (where (date '{$today}' - b.due_date) between 1 and 30), 0) as d30,
                coalesce(sum(b.remaining) filter (where (date '{$today}' - b.due_date) between 31 and 60), 0) as d60,
                coalesce(sum(b.remaining) filter (where (date '{$today}' - b.due_date) between 61 and 90), 0) as d90,
                coalesce(sum(b.remaining) filter (where (date '{$today}' - b.due_date) > 90), 0) as d90plus")->first();

        return ['piutang' => (int) $row->piutang, 'current' => (int) $row->current, 'd30' => (int) $row->d30, 'd60' => (int) $row->d60,
            'd90' => (int) $row->d90, 'd90plus' => (int) $row->d90plus];
    }

    /**
     * The printed number of each invoice's Invoice or Nota (its first number, a revision keeps it).
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function numbers(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Document::query()->where('source_type', 'invoice')->whereIn('source_id', $ids)->whereIn('type', ['INV', 'NOTA'])
            ->whereNotNull('number')->orderBy('id')->pluck('number', 'source_id')->map(fn ($n) => (string) $n)->all();
    }
}
