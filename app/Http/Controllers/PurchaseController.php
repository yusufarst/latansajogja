<?php

namespace App\Http\Controllers;

use App\Domain\Documents\DriftDetector;
use App\Domain\Purchases\PurchaseWriter;
use App\Domain\Purchases\SupplierPayments;
use App\Domain\Stock\Receiving;
use App\Enums\Capability;
use App\Enums\TaxMode;
use App\Exceptions\IdempotencyMismatch;
use App\Exceptions\StaleVersion;
use App\Models\Company;
use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Models\PurchasePayment;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Activity;
use App\Support\Availability;
use App\Support\BusinessDate;
use App\Support\CompanyFilter;
use App\Support\Copy;
use App\Support\Listing;
use App\Support\ProjectNavigation;
use App\Support\Tx;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S-41 *Daftar pembelian* (A-PUR-10), S-42 *Pembelian* to record (A-PUR-01), read and save (A-PUR-02) a purchase.
 * Every route needs `purchases.manage`, so purchase prices never reach anyone without it (VR-03).
 */
class PurchaseController extends Controller
{
    /** List status filter → stored statuses; `terbuka` (not received and not cancelled) is the default. */
    public const STATUS_FILTERS = [
        'terbuka' => ['draft', 'ordered', 'partially_received'],
        'draf' => ['draft'],
        'dipesan' => ['ordered'],
        'diterima_sebagian' => ['partially_received'],
        'diterima' => ['received'],
        'batal' => ['cancelled'],
        'semua' => [],
    ];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $q = trim((string) $request->query('q', ''));
        $status = array_key_exists((string) $request->query('status'), self::STATUS_FILTERS) ? (string) $request->query('status') : 'terbuka';
        $companyId = CompanyFilter::effective($request);
        $supplierId = (int) $request->query('supplier', 0);
        $projectId = (int) $request->query('project', 0);

        $query = Purchase::query()->visibleTo($user)
            ->with(['company:id,code,legal_name', 'supplier:id,name', 'project:id,number,title'])
            ->withCount('lines');
        if (self::STATUS_FILTERS[$status] !== []) {
            $query->whereIn('status', self::STATUS_FILTERS[$status]);
        }
        if ($companyId > 0) {
            $query->where('company_id', $companyId);
        }
        if ($supplierId > 0) {
            $query->where('supplier_id', $supplierId);
        }
        if ($projectId > 0) {
            $query->where('project_id', $projectId);
        }
        if ($q !== '') {
            $like = Listing::like($q);
            $query->where(fn (Builder $w) => $w
                ->whereHas('supplier', fn (Builder $s) => $s->whereRaw('lower(name) like ?', [$like]))
                ->orWhereHas('project', fn (Builder $p) => $p->whereRaw('lower(number) like ?', [$like])->orWhereRaw('lower(title) like ?', [$like]))
                ->orWhereHas('lines', fn (Builder $l) => $l->whereRaw('lower(name) like ?', [$like])));
        }
        $query->orderByDesc('order_date')->orderByDesc('id');
        $page = Listing::page($query, $request, fn (Purchase $p) => $p);
        $po = self::purchaseOrders(array_map(fn (Purchase $p) => $p->id, $page['data']));
        $balances = self::balances(array_map(fn (Purchase $p) => $p->id, $page['data']));

        return Inertia::render('purchases/index', [
            'purchases' => [
                'data' => array_map(fn (Purchase $p) => [
                    'id' => $p->id,
                    'status' => $p->status,
                    'status_label' => $p->statusLabel(),
                    'order_date' => $p->order_date->toDateString(),
                    'company' => $p->company->only(['id', 'code', 'legal_name']),
                    'supplier' => $p->supplier->only(['id', 'name']),
                    'project' => $p->project?->only(['id', 'number', 'title']),
                    'line_count' => (int) $p->lines_count,
                    'total' => $p->total,
                    // BR-81: what is still owed to the supplier, never below 0 (an overpayment shows as Lunas).
                    'remaining' => max(0, (int) ($balances[$p->id]->remaining ?? 0)),
                    'payment_status' => $balances[$p->id]->payment_status ?? null,
                    'payment_status_label' => isset($balances[$p->id]) ? PurchasePayment::BALANCE_LABELS[$balances[$p->id]->payment_status] : null,
                    'po_number' => $po[$p->id]['number'] ?? null,
                ], $page['data']),
                'meta' => $page['meta'],
            ],
            'filters' => [
                'q' => $q, 'status' => $status, 'company' => CompanyFilter::explicit($request) ?: null,
                'supplier' => $supplierId ?: null, 'project' => $projectId ?: null,
            ],
            'filterSupplier' => $supplierId > 0 ? Supplier::query()->whereKey($supplierId)->first(['id', 'name']) : null,
            'filterProject' => $projectId > 0 ? Project::query()->visibleTo($user)->whereKey($projectId)->first(['id', 'number', 'title']) : null,
            'statuses' => [
                'terbuka' => 'Belum selesai', 'draf' => 'Draf', 'dipesan' => 'Dipesan', 'diterima_sebagian' => 'Diterima sebagian',
                'diterima' => 'Diterima', 'batal' => 'Batal', 'semua' => 'Semua status',
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $project = $request->query('project') !== null
            ? Project::query()->visibleTo($user)->whereKey((int) $request->query('project'))->first()
            : null;
        if ($project !== null && $project->status->value === 'cancelled') {
            $project = null;
        }

        ProjectNavigation::activate($request, $project);

        return Inertia::render('purchases/show', [
            'purchase' => null,
            'prefill' => [
                'company_id' => $project?->company_id ?? (count($user->companyIds()) === 1 ? $user->companyIds()[0] : null),
                'project_id' => $project?->id,
                'order_date' => BusinessDate::today(),
                // A-PUR-01: from a project the lines start as its items, each *Masuk stok* by its product.
                'lines' => $project ? self::linesFromItems($project) : [],
            ],
            ...self::formOptions($user, null, $project?->id),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = PurchaseWriter::validate($request, $user);
        $existing = fn () => Purchase::query()->where('client_uuid', $data['client_uuid'])->first();

        $purchase = $existing();
        if ($purchase === null) {
            try {
                $purchase = Tx::run(function () use ($data, $user): Purchase {
                    $company = Company::query()->whereKey($data['company_id'])->lock('for share')->firstOrFail();
                    if (! $company->is_active) {
                        throw ValidationException::withMessages(['company_id' => __('purchases.company_invalid')]);
                    }
                    if ($data['project_id'] !== null) {
                        $project = Project::query()->whereKey($data['project_id'])->lock('for no key update')->firstOrFail();
                        if ($project->status->value === 'cancelled') {
                            throw ValidationException::withMessages(['project_id' => __('purchases.project_invalid')]);
                        }
                    }
                    $purchase = new Purchase(['company_id' => $company->id, 'status' => 'draft']);
                    $purchase->forceFill(['client_uuid' => $data['client_uuid'], 'created_by' => $user->id, 'updated_by' => $user->id]);
                    PurchaseWriter::write($purchase, $data, withLines: true);
                    Activity::log('A-PUR-01', $purchase, [
                        'supplier_id' => [null, $purchase->supplier_id],
                        'project_id' => [null, $purchase->project_id],
                        'total' => [null, $purchase->total],
                    ], companyId: $company->id, projectId: $purchase->project_id, userId: $user->id);

                    return $purchase;
                });
            } catch (UniqueConstraintViolationException $e) {
                $purchase = $existing() ?? throw $e;
            }
        } elseif ($purchase->company_id !== (int) $data['company_id'] || $purchase->supplier_id !== (int) $data['supplier_id']) {
            throw new IdempotencyMismatch;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PUR-01', 'success')]);

        return redirect()->route('purchases.show', $purchase, 303);
    }

    public function show(Request $request, Purchase $purchase): Response
    {
        $user = $request->user();
        $purchase->load(['company:id,code,legal_name', 'supplier:id,name,address,city,is_active', 'project:id,number,title,status', 'editor:id,name']);
        $lines = PurchaseLine::query()->where('purchase_id', $purchase->id)->with('product:id,code,track_stock,photo_sha256')
            ->orderBy('position')->orderBy('id')->get();
        $po = self::purchaseOrder($purchase);
        $received = Receiving::received($purchase->id);
        $cancelled = $purchase->status === 'cancelled';

        ProjectNavigation::activate($request, $purchase->project);

        return Inertia::render('purchases/show', [
            'purchase' => [
                'id' => $purchase->id,
                'status' => $purchase->status,
                'status_label' => $purchase->statusLabel(),
                'company' => $purchase->company->only(['id', 'code', 'legal_name']),
                'company_id' => $purchase->company_id,
                'supplier_id' => $purchase->supplier_id,
                'supplier' => $purchase->supplier->only(['id', 'name', 'address', 'city']),
                'project_id' => $purchase->project_id,
                'project' => $purchase->project ? [
                    'id' => $purchase->project->id,
                    'number' => $purchase->project->number,
                    'title' => $purchase->project->title,
                    'href' => route('projects.costs', $purchase->project_id, false),
                ] : null,
                'tax_mode' => $purchase->tax_mode->value,
                'order_date' => $purchase->order_date->toDateString(),
                'requested_delivery_date' => $purchase->requested_delivery_date?->toDateString(),
                'delivery_address' => $purchase->delivery_address,
                'po_title' => $purchase->po_title,
                'notes' => $purchase->notes,
                'subtotal' => $purchase->subtotal,
                'dpp' => $purchase->dpp,
                'ppn' => $purchase->ppn,
                'total' => $purchase->total,
                'cancel_reason' => $purchase->cancel_reason,
                'cancelled_at' => $purchase->cancelled_at?->toIso8601String(),
                'version' => $purchase->version,
                'updated_by_name' => $purchase->editor?->name,
                'lines' => $lines->map(fn (PurchaseLine $l) => [
                    'id' => $l->id,
                    'product_id' => $l->product_id,
                    'product_code' => $l->product?->code,
                    'track_stock' => (bool) $l->product?->track_stock,
                    'photo_url' => $l->product?->photoUrl('thumb'),
                    'project_item_id' => $l->project_item_id,
                    'name' => $l->name,
                    'specification' => $l->specification,
                    'quantity' => (string) $l->quantity,
                    'unit' => $l->unit,
                    'unit_price' => $l->unit_price,
                    'amount' => $l->amount,
                    'into_stock' => $l->into_stock,
                    'received' => (string) BigDecimal::of($received[$l->id] ?? '0')->toScale(3),
                ])->values(),
            ],
            'po' => $po,
            'linesEditable' => $purchase->linesEditable(),
            'availability' => [
                'A-PUR-02' => Availability::enabled(),
                'A-PUR-03' => $purchase->status === 'draft'
                    ? Availability::for('A-PUR-03', true, $lines->isNotEmpty())
                    : Availability::hidden(),
                'A-PUR-04' => in_array($purchase->status, ['ordered', 'partially_received'], true)
                    ? Availability::for('A-PUR-04', $user->can(Capability::InventoryManage->value), Receiving::hasRemaining($purchase))
                    : Availability::hidden(),
                'A-PUR-05' => $cancelled ? Availability::hidden() : Availability::enabled(),
                'A-PUR-07' => $cancelled ? Availability::hidden() : Availability::for('A-PUR-07', true, self::cancellable($purchase)),
                'A-PUR-11' => $cancelled || ($po !== null && $po['status'] !== 'void')
                    ? Availability::hidden()
                    : Availability::for('A-PUR-11', true, $lines->isNotEmpty()),
            ],
            ...self::payments($purchase),
            'prefill' => null,
            ...self::formOptions($user, $purchase, $request->query('project') !== null ? (int) $request->query('project') : null),
        ]);
    }

    public function update(Request $request, Purchase $purchase): RedirectResponse
    {
        $user = $request->user();
        $data = PurchaseWriter::validate($request, $user, $purchase);

        Tx::run(function () use ($purchase, $data, $user): void {
            $projectIds = array_values(array_unique(array_filter([$purchase->project_id, $data['project_id']])));
            sort($projectIds);
            foreach ($projectIds as $id) {
                Project::query()->whereKey($id)->lock('for no key update')->first();
            }
            /** @var Purchase $locked */
            $locked = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            StaleVersion::check((int) $data['version'], $locked->version, $locked->editor?->name);
            $before = $locked->only(['supplier_id', 'project_id', 'tax_mode', 'order_date', 'requested_delivery_date', 'delivery_address', 'po_title', 'notes', 'total']);
            $before['tax_mode'] = $locked->tax_mode->value;
            $before['order_date'] = $locked->order_date->toDateString();
            $before['requested_delivery_date'] = $locked->requested_delivery_date?->toDateString();

            if (! $locked->linesEditable()) {
                // A-PUR-02: once received or cancelled only the internal notes change.
                $notes = isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null;
                if ($notes === $locked->notes) {
                    return;
                }
                $locked->notes = $notes;
                $locked->save();
                Activity::log('A-PUR-02', $locked, ['notes' => [$before['notes'], $notes]],
                    companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

                return;
            }
            if ($data['project_id'] !== $locked->project_id && self::hasIssuedPurchaseOrder($locked)) {
                throw ValidationException::withMessages(['project_id' => __('purchases.project_locked')]);
            }
            if ($data['project_id'] !== null && $data['project_id'] !== $locked->project_id
                && Project::query()->whereKey($data['project_id'])->value('status') === 'cancelled') {
                throw ValidationException::withMessages(['project_id' => __('purchases.project_invalid')]);
            }

            PurchaseWriter::write($locked, $data, withLines: true);
            if ($before['project_id'] !== $locked->project_id) {
                // The PO draft follows its purchase's project (its signatory stays: the company is the same).
                Document::query()->where('source_type', 'purchase')->where('source_id', $locked->id)->where('status', 'draft')
                    ->get()->each(fn (Document $d) => $d->forceFill(['project_id' => $locked->project_id])->save());
            }
            $after = $locked->only(['supplier_id', 'project_id', 'delivery_address', 'po_title', 'notes', 'total']);
            $after['tax_mode'] = $locked->tax_mode->value;
            $after['order_date'] = $locked->order_date->toDateString();
            $after['requested_delivery_date'] = $locked->requested_delivery_date?->toDateString();
            $changes = [];
            foreach ($after as $key => $value) {
                if ($before[$key] !== $value) {
                    $changes[$key] = [$before[$key], $value];
                }
            }
            $changes['lines'] = [null, count($data['lines'])];
            Activity::log('A-PUR-02', $locked, $changes, companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-PUR-02', 'success')]);

        return back(303);
    }

    /**
     * Nothing received and no active supplier payment (A-PUR-07). A posted receipt moves the purchase to *Diterima
     * sebagian* or *Diterima* (BR-80), so the status carries the receipt check; supplier payments add theirs with
     * T-PUR-03.
     */
    /** A-PUR-07: nothing received and no active supplier payment (BR-80, BR-81). */
    public static function cancellable(Purchase $purchase): bool
    {
        return in_array($purchase->status, ['draft', 'ordered'], true) && ! SupplierPayments::hasActive($purchase->id);
    }

    /**
     * The `purchase_balances` rows of purchases that are not cancelled, by purchase id (BR-81).
     *
     * @param  list<int>  $ids
     * @return array<int, object>
     */
    private static function balances(array $ids): array
    {
        return DB::table('purchase_balances')->whereIn('purchase_id', $ids)->get()->keyBy('purchase_id')->all();
    }

    /**
     * S-42: the supplier payments of a purchase, newest first, and its balance (A-PUR-05, A-PUR-06; BR-81).
     *
     * @return array{payments: list<array<string, mixed>>, balance: array<string, mixed>|null, paymentMethods: list<array{value: string, label: string}>}
     */
    private static function payments(Purchase $purchase): array
    {
        $balance = self::balances([$purchase->id])[$purchase->id] ?? null;

        return [
            'payments' => PurchasePayment::query()->where('purchase_id', $purchase->id)->with('proof:id,original_name')
                ->orderByDesc('paid_date')->orderByDesc('id')->get()
                ->map(fn (PurchasePayment $p) => [
                    'id' => $p->id,
                    'paid_date' => $p->paid_date->toDateString(),
                    'amount' => $p->amount,
                    'method' => $p->method,
                    'method_label' => PurchasePayment::METHOD_LABELS[$p->method] ?? $p->method,
                    'reference' => $p->reference,
                    'proof' => $p->proof ? ['name' => $p->proof->original_name, 'href' => route('attachments.show', $p->proof->id, false)] : null,
                    'status' => $p->status,
                    'status_label' => $p->status === 'void' ? 'Dibatalkan' : null,
                    'void_reason' => $p->void_reason,
                    'availability' => ['A-PUR-06' => $p->status === 'active' ? Availability::enabled() : Availability::hidden()],
                ])->values()->all(),
            'balance' => $balance === null ? null : [
                'total' => (int) $balance->total,
                'paid' => (int) $balance->paid,
                'remaining' => (int) $balance->remaining,
                'status' => $balance->payment_status,
                'status_label' => PurchasePayment::BALANCE_LABELS[$balance->payment_status],
            ],
            'paymentMethods' => array_map(fn (string $value, string $label) => ['value' => $value, 'label' => $label],
                array_keys(PurchasePayment::METHOD_LABELS), PurchasePayment::METHOD_LABELS),
        ];
    }

    public static function hasIssuedPurchaseOrder(Purchase $purchase): bool
    {
        return Document::query()->where('source_type', 'purchase')->where('source_id', $purchase->id)
            ->where('status', '<>', 'draft')->exists();
    }

    /**
     * The PO to show for a purchase: the open draft, else the current final, else the latest voided one.
     *
     * @return array{id: int, status: string, status_label: string, number: string|null, drift: bool, href: string}|null
     */
    public static function purchaseOrder(Purchase $purchase): ?array
    {
        $document = Document::query()->where('source_type', 'purchase')->where('source_id', $purchase->id)
            ->whereIn('status', ['draft', 'final', 'void'])
            ->orderByRaw("case status when 'draft' then 0 when 'final' then 1 else 2 end")->orderByDesc('id')->first();

        return $document === null ? null : [
            'id' => $document->id,
            'status' => $document->status,
            'status_label' => Document::STATUS_LABELS[$document->status],
            'number' => $document->printedNumber(),
            'drift' => DriftDetector::drifted($document),
            'href' => route('documents.show', $document, false),
        ];
    }

    /**
     * The current PO number of each purchase (final or revised in place), for list rows.
     *
     * @param  list<int>  $ids
     * @return array<int, array{number: string|null}>
     */
    public static function purchaseOrders(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Document::query()->where('source_type', 'purchase')->whereIn('source_id', $ids)->where('status', 'final')
            ->get(['source_id', 'number', 'revision'])
            ->mapWithKeys(fn (Document $d) => [(int) $d->source_id => ['number' => $d->printedNumber()]])->all();
    }

    /** @return list<array<string, mixed>> */
    public static function linesFromItems(Project $project): array
    {
        return ProjectItem::query()->where('project_id', $project->id)->with('product:id,track_stock')
            ->orderBy('position')->orderBy('id')->get()
            ->map(fn (ProjectItem $item) => [
                'product_id' => $item->product_id,
                'product_code' => null,
                'track_stock' => (bool) $item->product?->track_stock,
                'project_item_id' => $item->id,
                'name' => $item->name,
                'specification' => $item->specification,
                'quantity' => (string) $item->quantity,
                'unit' => $item->unit,
                'unit_price' => 0,
                'into_stock' => (bool) $item->product?->track_stock,
            ])->values()->all();
    }

    /**
     * Choices for the purchase form: active companies in scope with their PO title and tax mode defaults, active
     * suppliers, open projects in scope with their items, the tax modes and the PO titles.
     *
     * @return array<string, mixed>
     */
    private static function formOptions(User $user, ?Purchase $purchase, ?int $itemsProjectId = null): array
    {
        $today = BusinessDate::today();
        $companies = Company::query()->whereIn('id', $user->companyIds())
            ->where(fn ($w) => $w->where('is_active', true)->when($purchase, fn ($q) => $q->orWhere('id', $purchase->company_id)))
            ->orderBy('code')->get();
        $projects = Project::query()->visibleTo($user)
            ->where(fn ($w) => $w->whereNotIn('status', ['cancelled', 'completed', 'completed_with_note'])
                ->when($purchase?->project_id, fn ($q) => $q->orWhere('id', $purchase->project_id)))
            ->orderByDesc('created_at')->limit(500)->get(['id', 'number', 'title', 'company_id']);
        // The items a line may link to: those of the project chosen in the form (?project=), else the saved one.
        $itemsProject = $itemsProjectId !== null
            ? Project::query()->visibleTo($user)->whereKey($itemsProjectId)->value('id')
            : $purchase?->project_id;
        $items = $itemsProject
            ? ProjectItem::query()->where('project_id', $itemsProject)->orderBy('position')->orderBy('id')->get(['id', 'project_id', 'name', 'unit'])
            : collect();

        return [
            'companies' => $companies->map(fn (Company $c) => [
                'id' => $c->id,
                'code' => $c->code,
                'legal_name' => $c->legal_name,
                'po_title' => $c->po_title,
                'tax_mode' => $c->taxOn($today)->isPkp ? TaxMode::Exclusive->value : TaxMode::None->value,
            ])->values(),
            'suppliers' => Supplier::query()->where(fn ($w) => $w->where('is_active', true)
                ->when($purchase, fn ($q) => $q->orWhere('id', $purchase->supplier_id)))
                ->orderByRaw('lower(name)')->get(['id', 'name', 'address', 'city']),
            'projects' => $projects->map(fn (Project $p) => $p->only(['id', 'number', 'title', 'company_id']))->values(),
            'projectItems' => $items->map(fn (ProjectItem $i) => $i->only(['id', 'project_id', 'name', 'unit']))->values(),
            'taxModes' => array_combine(array_map(fn ($m) => $m->value, TaxMode::cases()), array_map(fn ($m) => $m->label(), TaxMode::cases())),
            'poTitles' => Purchase::PO_TITLES,
            'today' => $today,
        ];
    }
}
