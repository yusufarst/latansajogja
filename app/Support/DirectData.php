<?php

namespace App\Support;

use App\Domain\Documents\DocumentPack;
use App\Domain\Documents\DocumentType;
use App\Domain\Documents\DriftDetector;
use App\Domain\Projects\ProjectTotals;
use App\Enums\Capability;
use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\Client;
use App\Models\Company;
use App\Models\Delivery;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\OpeningReceivable;
use App\Models\Product;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\StockRecord;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Explicit read projection for the original HTML renderer. Writes use the registered controllers. */
final class DirectData
{
    public function __construct(private readonly User $user) {}

    public static function actor(User $u): array
    {
        return ['id' => (string) $u->id, 'name' => $u->name, 'job' => $u->role->label(), 'role' => $u->role->value,
            'active' => $u->is_active, 'email' => $u->email, 'two' => $u->hasConfirmedTwoFactor(), 'version' => $u->version,
            'grants' => array_map('strval', $u->companyIds()), 'purchases' => $u->hasCapability(Capability::PurchasesManage),
            'reports' => $u->hasCapability(Capability::ReportsView), 'profit' => $u->hasCapability(Capability::ReportsProfit),
            'adjust' => $u->hasCapability(Capability::InventoryAdjust), 'import' => $u->hasCapability(Capability::DataImport),
            'correct' => $u->hasCapability(Capability::DocumentsCorrect), 'override' => $u->hasCapability(Capability::ProjectsOverride),
            'finalize' => $u->hasCapability(Capability::DocumentsFinalize)];
    }

    public function read(): array
    {
        $u = $this->user;
        $ids = $u->companyIds();
        $buy = $u->hasCapability(Capability::PurchasesManage);
        $canAdmin = $u->isOwner() && request()->session()->get('auth.password_confirmed_at', 0) >= time() - (int) config('auth.password_timeout', 10800);
        $companies = Company::query()->visibleTo($u)->with(['bankAccounts', 'signatories', 'taxSettings'])->orderBy('code')->get();
        $data = ['packTypes' => DocumentType::codes(),
            'uploadKinds' => DocumentPack::uploadLabels(),
            'packPresets' => DocumentPack::PRESETS,
            'legalForms' => ['PT', 'CV', 'UD', 'Firma', 'Koperasi', 'Perorangan'], 'company' => (string) (CompanyFilter::effective(request()) ?: $companies->first()?->id), 'confirmed' => $canAdmin, 'reports' => class_exists(DirectReports::class) ? DirectReports::read($u) : [],
            'companies' => $companies->map(fn ($c) => [
                'id' => (string) $c->id, 'version' => $c->version, 'active' => $c->is_active, 'name' => $c->legal_name, 'code' => $c->code,
                'logo' => $c->logo_sha256 ? ['data' => CompanyImages::previewDataUri($c, $c->logo_sha256)] : null,
                'office' => (string) $c->address, 'city' => $c->city, 'phone' => $c->phone, 'email' => $c->email, 'legalForm' => $c->legal_form,
                'npwp' => $c->npwp, 'nib' => $c->nib, 'negative' => $c->stock_negative_allowed, 'terms' => $c->payment_terms_text, 'days' => $c->due_days,
                'valid' => $c->quotation_validity_days, 'po' => $c->po_title, 'locked' => $c->codeLocked(),
                'banks' => $c->bankAccounts->map(fn ($b) => ['id' => (string) $b->id, 'name' => $b->bank_name, 'number' => $b->account_number,
                    'holder' => $b->account_holder, 'branch' => $b->branch, 'active' => $b->is_active, 'main' => $b->is_default]),
                'signers' => $c->signatories->map(fn ($s) => ['id' => (string) $s->id, 'name' => $s->name, 'post' => $s->position,
                    'active' => $s->is_active, 'main' => $s->is_default, 'keys' => $s->default_for_types]),
                'taxes' => $c->taxSettings->sortBy('effective_from')->values()->map(fn ($t) => ['start' => $t->effective_from->format('Y-m-d'),
                    'rate' => (float) $t->ppn_rate, 'numer' => $t->dpp_numerator, 'denom' => $t->dpp_denominator, 'down' => $t->rounding === 'down', 'pkp' => $t->is_pkp]),
            ]), 'staff' => $canAdmin && request()->is('settings/users') ? User::query()->orderBy('name')->get()->map(self::actor(...)) : [],
        ];
        if (! $ids) {
            return $data;
        }
        $data['clients'] = Client::query()->with(['units', 'contacts'])->orderBy('name')->get()->map(fn ($c) => [
            'defaultPack' => $c->default_pack, 'id' => (string) $c->id, 'version' => $c->version, 'active' => $c->is_active, 'name' => $c->name, 'kind' => ucfirst($c->kind),
            'address' => $c->address, 'city' => $c->city, 'npwp' => $c->npwp, 'phone' => $c->phone, 'email' => $c->email, 'note' => $c->notes,
            'units' => $c->units->map(fn ($a) => ['id' => (string) $a->id, 'name' => $a->name, 'city' => $a->city, 'address' => $a->address, 'active' => $a->is_active]),
            'contacts' => $c->contacts->map(fn ($a) => ['id' => (string) $a->id, 'name' => $a->name, 'post' => $a->position, 'nip' => $a->nip, 'phone' => $a->phone,
                'email' => $a->email, 'unit' => $c->units->firstWhere('id', $a->client_unit_id)?->name, 'tags' => array_map('strtoupper', $a->roles ?? []), 'active' => $a->is_active]),
        ]);
        $data['suppliers'] = Supplier::query()->orderBy('name')->get(['id', 'name', 'address', 'city', 'npwp', 'phone', 'email', 'contact_name as contact', 'notes as note', 'version', 'is_active as active']);
        $data['products'] = Product::query()->with('barcodes')->orderBy('name')->get()->map(fn ($p) => [
            'id' => (string) $p->id, 'version' => $p->version, 'sku' => $p->code, 'name' => $p->name, 'spec' => $p->specification,
            'service' => $p->kind === 'service', 'track' => $p->track_stock, 'unit' => $p->unit, 'price' => (int) $p->default_price,
            'active' => $p->is_active, 'codes' => $p->barcodes->pluck('barcode'), 'photo' => $p->photoUrl('thumb'),
        ]);
        $data['balances'] = DB::table('stock_balances')->whereIn('company_id', $ids)->get(['company_id', 'product_id', 'quantity', ...($buy ? ['value', 'last_cost', 'cost_incomplete'] : [])]);
        $data['movements'] = DB::table('stock_movements as m')->whereIn('m.company_id', $ids)
            ->leftJoin('stock_record_lines as l', 'l.id', '=', 'm.stock_record_line_id')
            ->leftJoin('stock_records as r', 'r.id', '=', 'l.stock_record_id')
            ->orderBy('m.occurred_at')->orderBy('m.id')->get([
                'm.company_id', 'm.stock_record_line_id', 'm.product_id', 'm.business_date', 'm.kind', 'm.quantity', 'r.number',
                DB::raw('sum(m.quantity) over (partition by m.company_id,m.product_id order by m.occurred_at,m.id) as running'),
                ...($buy ? ['m.value', 'm.cost_incomplete'] : []),
            ])->map(fn ($m) => [...(array) $m, 'label' => __('stock.kinds.'.$m->kind)]);
        $data['stock'] = StockRecord::query()->visibleTo($u)->with(['creator:id,name', 'poster:id,name', 'lines' => fn ($q) => $q->select(['id', 'stock_record_id', 'product_id', 'quantity', 'system_quantity', 'counted_quantity', 'counted_at', ...($buy ? ['purchase_line_id', 'unit_cost'] : [])])])
            ->latest('id')->get(['id', 'company_id', 'type', 'status', 'number', 'record_date', 'source', 'posted_at', 'posted_by', 'created_by', 'version', 'reason', 'project_id', 'scope', 'cancel_reason', 'note', ...($buy ? ['purchase_id', 'supplier_id', 'supplier_reference'] : [])]);
        $projects = Project::query()->visibleTo($u)->with('items')->latest('updated_at')->get();
        $data['totals'] = ProjectTotals::many($projects);
        $data['projects'] = $projects->map(fn ($p) => [
            'id' => $p->number, 'serverId' => $p->id, 'version' => $p->version, 'scope' => (string) $p->company_id, 'name' => $p->title,
            'clientId' => (string) $p->client_id, 'unitId' => $p->client_unit_id, 'contactId' => $p->client_contact_id,
            'date' => $p->updated_at->format('Y-m-d'), 'createdAt' => $p->created_at->format('Y-m-d'), 'channel' => Project::CHANNELS[$p->channel],
            'tax' => match ($p->tax_mode->value) {
                'exclusive' => 'Belum termasuk PPN','inclusive' => 'Sudah termasuk PPN',default => 'Tanpa PPN'
            },
            'closed' => $p->status->isClosed() ? $p->status->label() : null, 'explanation' => $p->cancel_reason ?? $p->completion_note, 'order' => $p->client_order_number, 'orderDate' => $p->client_order_date?->format('Y-m-d'),
            'orderKind' => $p->client_order_kind, 'orderRecordedAt' => $p->order_recorded_at?->format('Y-m-d'),
            'projectFacts' => $p->facts, 'pack' => $p->pack,
            'items' => $p->items->map(fn ($i) => ['serverId' => $i->id, 'productId' => $i->product_id, 'itemId' => $i->product_id ? (string) $i->product_id : null,
                'service' => $i->kind === 'service', 'name' => $i->name, 'spec' => $i->specification, 'n' => (float) $i->quantity, 'price' => (int) $i->unit_price, 'unit' => $i->unit]),
        ]);
        $documents = Document::query()->visibleTo($u)->orderBy('id')->get(['id', 'company_id', 'project_id', 'type', 'source_id', 'source_type', 'status', 'version', 'number', 'document_date', 'signatory_id', 'fields', 'revision', 'revision_reason', 'void_reason', 'finalized_at', 'finalized_by', 'page_count', 'snapshot', 'source_hash', 'sequence', 'issue_year', 'parent_document_id']);
        $visibleCompanies = $documents->pluck('company_id', 'id');
        $scopeRows = DB::table('document_deliveries')->whereIn('document_id', $documents->pluck('id'))->get(['document_id', 'delivery_id'])->groupBy('document_id');
        $data['documents'] = $documents->map(static function (Document $document) use ($scopeRows, $visibleCompanies): array {
            return [...$document->makeHidden(['snapshot', 'source_hash', 'sequence', 'issue_year', 'parent_document_id'])->toArray(),
                'parent_document_id' => $document->parent_document_id !== null && $visibleCompanies->get($document->parent_document_id) === $document->company_id ? $document->parent_document_id : null,
                'deliveryScope' => ($scopeRows->get($document->id) ?? collect())->pluck('delivery_id')->all(),
                'drift' => $document->type === 'PO' && $document->status === 'final' && DriftDetector::drifted($document),
                'by' => $document->snapshot['meta']['finalized_by'] ?? null,
                'frozen_signer' => $document->snapshot['signatory']['name'] ?? null,
                'frozen_position' => $document->snapshot['signatory']['position'] ?? null];
        });
        $data['signed'] = DB::table('issued_document_files')->whereIn('document_id', $documents->pluck('id'))->orderBy('position')
            ->get(['id', 'document_id', 'position', 'original_name as name', 'actor_name as actor', 'reason', 'created_at', 'size_bytes']);
        $data['profiles'] = DB::table('document_profiles')->whereIn('company_id', $ids)->when(! $buy, fn ($q) => $q->where('type', '<>', 'PO'))
            ->orderBy('version')->get(['company_id', 'purpose', 'type', 'version', 'settings', 'actor_name', 'created_at']);
        $data['attachments'] = Attachment::query()->visibleTo($u)->withInternal()->latest('id')->get()->map(fn ($a) => [
            'id' => (string) $a->id, 'scope' => (string) $a->company_id, 'project' => $a->project_id, 'kind' => $a->kindLabel(), 'kindCode' => $a->kind, 'internal' => $a->is_internal,
            'name' => $a->original_name, 'no' => $a->reference_number, 'date' => $a->reference_date?->format('Y-m-d') ?? substr((string) $a->created_at, 0, 10),
            'data' => '/attachments/'.$a->id, 'url' => '/attachments/'.$a->id,
        ]);
        $data['deliveries'] = Delivery::query()->visibleTo($u)->with(['lines', 'returns:id,delivery_id,number,return_date,reason,note,status,cancel_reason', 'returns.lines'])->orderBy('id')->get(['id', 'project_id', 'kind', 'status', 'send_date', 'address', 'recipient_name', 'received_date', 'received_by', 'receipt_attachment_id', 'notes', 'cancel_reason', 'version']);
        $data['invoices'] = Invoice::query()->visibleTo($u)->with(['payments:id,invoice_id,received_date,cash_amount,method,bank_account_id,reference,status,void_reason,proof_attachment_id', 'payments.deductions', 'deliveries:id'])->orderBy('id')->get(['id', 'project_id', 'kind', 'layout', 'termin_no', 'termin_percent', 'termin_amount', 'status', 'bank_account_id', 'subtotal', 'dpp', 'ppn', 'total', 'billed_date', 'due_date', 'version', 'tax_invoice_number']);
        $data['opening'] = OpeningReceivable::query()->visibleTo($u)->with('collections:id,opening_receivable_id,received_date,cash_amount,method,bank_account_id,reference,deduction_type,deduction_amount,status,void_reason')->orderByDesc('id')->get(['id', 'company_id', 'client_id', 'project_id', 'number', 'legacy_reference', 'effective_date', 'amount', 'due_date', 'notes', 'status', 'void_reason']);
        if ($buy) {
            $data['purchases'] = Purchase::query()->visibleTo($u)->with('lines')->latest('id')->get(['id', 'company_id', 'project_id', 'supplier_id', 'status', 'tax_mode', 'order_date', 'requested_delivery_date', 'delivery_address', 'po_title', 'notes', 'total', 'version', 'cancel_reason']);
            $data['supplierPayments'] = DB::table('purchase_payments')->whereIn('company_id', $ids)->get(['id', 'purchase_id', 'amount', 'method', 'paid_date', 'reference', 'status', 'void_reason']);
            $data['costs'] = DB::table('project_costs')->whereIn('company_id', $ids)->get(['id', 'project_id', 'description', 'cost_date', 'category', 'amount', 'proof_attachment_id']);
        }
        $data['history'] = ActivityLog::query()->where(function ($q) use ($ids, $u) {
            $q->whereIn('company_id', $ids);
            if ($u->hasCapability(Capability::AuditView)) {
                $q->orWhereNull('company_id');
            }
        })->when(! $u->isOwner(), fn ($q) => $q->whereNotNull('project_id'))
            ->when(! $buy, fn ($q) => $q->where('action', 'not like', 'A-PUR-%')->where('subject_type', 'not ilike', '%purchase%')
            )
            ->latest('occurred_at')->latest('id')->get(['id', 'actor_name', 'user_id', 'occurred_at', 'company_id', 'project_id', 'action', 'changes', 'reason', 'subject_type', 'subject_id'])
            ->map(fn ($a) => ['eventId' => $a->id, 'actorId' => $a->user_id, 'actorName' => $a->actor_name, 'timestamp' => $a->occurred_at->toIso8601String(),
                'companyId' => (string) $a->company_id, 'projectId' => $a->project_id, 'action' => ActivityPresenter::present($a, $u)['label'], 'code' => $a->action, 'reason' => in_array($a->action, ['A-PRJ-10', 'A-PRJ-12'], true) ? $a->reason : null]);

        return $data;
    }
}
