<?php

namespace App\Http\Controllers;

use App\Domain\Billing\InvoiceDocuments;
use App\Domain\Documents\DocumentDrafts;
use App\Domain\Documents\DocumentPdf;
use App\Domain\Documents\DocumentProfiles;
use App\Domain\Documents\DocumentScope;
use App\Domain\Documents\DocumentType;
use App\Domain\Documents\DriftDetector;
use App\Domain\Documents\JointRecordSnapshot;
use App\Domain\Documents\ReceiptSnapshot;
use App\Domain\Documents\SignedFiles;
use App\Domain\Numbering\DocumentNumber;
use App\Enums\Capability;
use App\Exceptions\StaleVersion;
use App\Models\Company;
use App\Models\CompanySignatory;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\Purchase;
use App\Support\Activity;
use App\Support\Availability;
use App\Support\BusinessDate;
use App\Support\CompanyFilter;
use App\Support\Copy;
use App\Support\Listing;
use App\Support\ProjectNavigation;
use App\Support\Quantity;
use App\Support\Tx;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S-30 *Editor dokumen*: create a draft from its source (A-DOC-02), open it (A-DOC-03), save its own fields
 * (A-DOC-05) and delete a draft (A-DOC-12). Finals are read-only here; finalize, revise and void have their own
 * controllers.
 */
class DocumentController extends Controller
{
    /** The status filter of S-31: every state of a document, or one. */
    public const STATUS_FILTERS = ['semua' => 'Semua status', 'register' => 'Register nomor', 'draft' => 'Draf', 'final' => 'Final', 'revised' => 'Direvisi', 'void' => 'Batal'];

    /**
     * S-31 *Daftar dokumen* (A-DOC-13): the documents of every project in the user's scope and company filter, newest
     * document date first, 25 per page. A PO shows only with `purchases.manage` (it prints purchase prices, VR-03).
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $types = collect(DocumentType::codes())
            ->reject(fn (string $code) => $code === 'PO' && ! $user->hasCapability(Capability::PurchasesManage))
            ->mapWithKeys(fn (string $code) => [$code => DocumentType::of($code)->label])->all();
        $q = trim((string) $request->query('q', ''));
        $type = array_key_exists((string) $request->query('type'), $types) ? (string) $request->query('type') : '';
        $status = array_key_exists((string) $request->query('status'), self::STATUS_FILTERS) ? (string) $request->query('status') : 'semua';
        $from = self::dateParam($request, 'from');
        $to = self::dateParam($request, 'to');
        $companyId = CompanyFilter::effective($request);

        $query = Document::query()->visibleTo($user)
            ->leftJoin('projects as p', 'p.id', '=', 'documents.project_id')
            ->leftJoin('clients as c', 'c.id', '=', 'p.client_id')
            ->select('documents.*', 'p.number as project_number', 'p.title as project_title', 'c.name as client_name');
        if ($companyId > 0) {
            $query->where('documents.company_id', $companyId);
        }
        if ($type !== '') {
            $query->where('documents.type', $type);
        }
        if ($status === 'register') {
            // Draft revisions can already carry the root number. They are not new register entries.
            $query->whereNotNull('documents.number')->where('documents.status', '<>', 'draft');
        } elseif ($status !== 'semua') {
            $query->where('documents.status', $status);
        }
        if ($from !== '') {
            $query->where('documents.document_date', '>=', $from);
        }
        if ($to !== '') {
            $query->where('documents.document_date', '<=', $to);
        }
        if ($q !== '') {
            $like = Listing::like($q);
            $query->where(fn ($w) => $w->whereRaw('lower(documents.number) like ?', [$like])
                ->orWhereRaw('lower(p.number) like ?', [$like])->orWhereRaw('lower(p.title) like ?', [$like])
                ->orWhereRaw('lower(c.name) like ?', [$like]));
        }
        if ($status === 'register') {
            $query->orderByDesc('documents.finalized_at');
        }
        $query->orderByDesc('documents.document_date')->orderByDesc('documents.id');

        $page = Listing::page($query, $request, fn (Document $d) => $d);
        $companies = Company::query()->visibleTo($user)->get(['id', 'code', 'legal_name'])->keyBy('id');

        return Inertia::render('documents/index', [
            'documents' => [
                'data' => array_map(fn (Document $d) => [
                    'id' => $d->id,
                    'type' => $d->type,
                    'type_label' => DocumentType::of($d->type)->label,
                    'number' => $d->printedNumber(),
                    'status' => $d->status,
                    'status_label' => Document::STATUS_LABELS[$d->status],
                    'document_date' => $d->document_date->toDateString(),
                    'company' => $companies[$d->company_id]?->only(['id', 'code', 'legal_name']),
                    'project' => $d->project_id === null ? null : ['id' => $d->project_id, 'number' => $d->getAttribute('project_number'), 'title' => $d->getAttribute('project_title')],
                    'client' => $d->getAttribute('client_name'),
                    'href' => route('documents.show', $d, false),
                    // A-DOC-08: a final, revised or voided document has its stored PDF; a draft is downloaded from its editor.
                    'download_url' => $d->isDraft() ? null : route('documents.download', $d, false),
                ], $page['data']),
                'meta' => $page['meta'],
            ],
            'filters' => [
                'q' => $q, 'type' => $type, 'status' => $status, 'company' => CompanyFilter::explicit($request) ?: null, 'from' => $from, 'to' => $to,
            ],
            'typeOptions' => $types,
            'statusOptions' => self::STATUS_FILTERS,
        ]);
    }

    /** A `Y-m-d` date of the query string, else an empty string (an invalid date is ignored, never an error). */
    private static function dateParam(Request $request, string $key): string
    {
        $value = (string) $request->query($key, '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)) ? $value : '';
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(DocumentType::codes())],
            'source_id' => ['nullable', 'integer'],
            'client_uuid' => ['required', 'uuid'],
        ]);
        if (in_array($data['type'], InvoiceDocuments::FROM_INVOICE, true)) {
            // A Kuitansi or an SPP is made from one final invoice of this project, inside the user's company scope.
            $invoice = Invoice::query()->visibleTo($request->user())->where('project_id', $project->id)->whereKey((int) ($data['source_id'] ?? 0))->first();
            if ($invoice === null) {
                throw ValidationException::withMessages(['source_id' => __('billing.invoice_missing')]);
            }
            [$document] = InvoiceDocuments::createDependent($project, $invoice, $data['type'], $data['client_uuid'], $request->user());

            return redirect()->route('documents.show', $document, 303);
        }
        [$document, $created] = DocumentDrafts::create($project, $data['type'], $data['client_uuid'], $request->user());

        unset($created);

        return redirect()->route('documents.show', $document, 303);
    }

    public function show(Request $request, Document $document): Response
    {
        $user = $request->user();
        $document->load(['project:id,number,title,company_id,status', 'company:id,code,legal_name', 'editor:id,name']);
        $type = $document->type();
        $manage = $user->hasCapability(Capability::ProjectsManage);
        $draft = $document->isDraft();
        $readiness = null;
        if ($draft && $type->isBuilt()) {
            $builder = $type->builder();
            $readiness = $builder->readiness($document, $builder->build($document))->toArray();
        }
        $versions = Document::query()->where('lineage_id', $document->lineage_id)->orderByDesc('revision')
            ->get(['id', 'revision', 'status', 'number', 'document_date', 'finalized_at', 'void_reason']);
        $openRevision = $versions->firstWhere('status', 'draft');
        $date = $document->document_date->toDateString();
        $issueYear = $document->issue_year ?? DocumentNumber::issueYear($date);
        $projectOpen = $document->project === null || $document->project->status->value !== 'cancelled';
        $delivery = $document->source_type === 'delivery' ? Delivery::query()->find($document->source_id) : null;
        // BR-65: an invoice with an active payment cannot be voided; the editor says how many payments stand in the way.
        $activePayments = in_array($document->type, ['INV', 'NOTA'], true)
            ? (int) Invoice::query()->whereKey($document->source_id)->withCount(['payments as active_payments' => fn ($q) => $q->where('status', 'active')])->value('active_payments')
            : 0;

        ProjectNavigation::activate($request, $document->project);

        return Inertia::render('documents/show', [
            'document' => [
                'id' => $document->id,
                'type' => $type->code,
                'type_label' => $type->label,
                'title' => $type->code === 'PO' ? (string) Purchase::query()->whereKey($document->source_id)->value('po_title') : $type->title,
                'status' => $document->status,
                'status_label' => Document::STATUS_LABELS[$document->status],
                'number' => $document->printedNumber(),
                'revision' => $document->revision,
                'revision_reason' => $document->revision_reason,
                'version' => $document->version,
                'document_date' => $date,
                'signatory_id' => $document->signatory_id,
                'fields' => [
                    // BAST and BAPB (E-04, E-07): the scope is the document's own list of deliveries.
                    'scope' => DocumentScope::has($document->type) ? DocumentScope::ids($document) : [],
                    'show_values' => (bool) ($document->fields['show_values'] ?? false),
                    'result' => $document->fields['result'] ?? null,
                    'result_note' => $document->fields['result_note'] ?? null,
                    'validity_date' => $document->fields['validity_date'] ?? null,
                    // KW and KWP (docs/09 §4.6, §4.6a): who pays, the client or the treasurer (F-06).
                    'payer' => in_array($document->type, ['KW', 'KWP'], true) ? ($document->fields['payer'] ?? 'client') : null,
                    'amount' => $document->type === 'SPP' ? (int) ($document->fields['amount'] ?? 0) : null,
                    // A Surat Jalan shows what it prints: the revision's own entry, else the delivery's.
                    'notes' => $delivery && $document->revision > 0 && ! array_key_exists('notes', $document->fields ?? [])
                        ? $delivery->notes : ($document->fields['notes'] ?? null),
                    'address' => $delivery && ! array_key_exists('address', $document->fields ?? [])
                        ? $delivery->address : ($document->fields['address'] ?? null),
                ],
                'finalized_at' => $document->finalized_at?->toIso8601String(),
                'finalized_by_name' => $draft ? null : ($document->snapshot['meta']['finalized_by'] ?? 'Pelaku tidak tercatat'),
                'voided_at' => $document->voided_at?->toIso8601String(),
                'void_reason' => $document->void_reason,
                'page_count' => $document->page_count,
                'drift' => DriftDetector::drifted($document),
                'updated_by_name' => $document->editor?->name,
                'file_name' => DocumentPdf::fileName($document),
                'preview_url' => route('documents.preview', ['document' => $document, 'v' => $document->version], false),
                'download_url' => route('documents.download', $document, false),
                'signed_files' => SignedFiles::history($document),
                'profile' => $draft ? DocumentProfiles::latest($document->company_id, 'template', $document->type) : null,
                'profile_version' => $document->fields['profile_version'] ?? null,
                'profile_values' => $document->fields['profile_values'] ?? [],
                'orientation' => $draft ? (DocumentProfiles::latest($document->company_id, 'template', $document->type)['settings']['orientation'] ?? 'portrait') : ($document->snapshot['profile']['orientation'] ?? 'portrait'),
                'can_sign' => $manage && $projectOpen && $document->status === 'final',
                // A Surat Jalan prints its delivery: its date is the send date and, before a revision, its address and notes
                // are edited on the delivery form (docs/09 §4.2).
                'delivery' => $delivery ? [
                    'id' => $delivery->id,
                    'status' => $delivery->status,
                    'status_label' => $delivery->statusLabel(),
                    'send_date' => $delivery->send_date->toDateString(),
                    'address' => $delivery->address,
                    'notes' => $delivery->notes,
                    'edit_href' => $delivery->status === 'draft' && $manage ? route('deliveries.edit', $delivery, false) : null,
                    'stage_href' => route('projects.deliveries', $delivery->project_id, false),
                ] : null,
            ],
            'project' => $document->project ? [
                'id' => $document->project->id,
                'number' => $document->project->number,
                'title' => $document->project->title,
                'order_url' => route('projects.order', $document->project, false),
            ] : null,
            // Where *Kembali* leads: the purchase of a PO, else the project stage of the document.
            'back' => $document->source_type === 'purchase'
                ? ['label' => 'Pembelian', 'href' => route('purchases.show', $document->source_id, false)]
                : ($document->project ? ['label' => $document->project->number, 'href' => route(match (true) {
                    $document->source_type === 'delivery' => 'projects.deliveries',
                    in_array($document->source_type, ['invoice', 'kuitansi', 'payment'], true) => 'projects.billing',
                    DocumentScope::has($document->type) => 'projects.documents',
                    default => 'projects.order',
                }, $document->project, false)] : null),
            // BAST and BAPB: the deliveries a record may cover, and where the facts of *Data untuk dokumen* are entered.
            'scope' => DocumentScope::has($document->type) ? $this->scopeOptions($document) : null,
            'followsNote' => $type->code === 'LKW' ? __('billing.kuitansi_follows') : null,
            'factsHref' => $document->project ? route('projects.documents', ['project' => $document->project, 'lengkapi' => 1], false) : null,
            'company' => $document->company->only(['id', 'code', 'legal_name']),
            'readiness' => $readiness,
            'signatories' => CompanySignatory::query()->where('company_id', $document->company_id)->where('is_active', true)
                ->orderBy('name')->get(['id', 'name', 'position']),
            'versions' => $versions->map(fn (Document $v) => [
                'id' => $v->id,
                'revision' => $v->revision,
                'status' => $v->status,
                'status_label' => Document::STATUS_LABELS[$v->status],
                'number' => $v->printedNumber(),
                'document_date' => $v->document_date->toDateString(),
                'finalized_at' => $v->finalized_at?->toIso8601String(),
            ])->values(),
            'revisionDraftId' => $openRevision && $openRevision->id !== $document->id ? $openRevision->id : null,
            'yearNote' => $draft && $issueYear < (int) substr(BusinessDate::today(), 0, 4)
                ? __('documents.earlier_year', ['tahun' => $issueYear]) : null,
            // BR-37: a revision of an Invoice or a Nota keeps the original document date, and with it its tax version.
            'dateLocked' => $draft && self::keepsOriginalDate($document) ? __('documents.revision_date_locked', ['type' => $type->label]) : null,
            'availability' => [
                // A Lampiran Kuitansi has nothing of its own to edit: it follows its Kuitansi.
                'A-DOC-05' => Availability::for('A-DOC-05', $manage && $draft && $projectOpen && $type->code !== 'LKW'),
                'A-DOC-06' => $draft && $type->code !== 'LKW'
                    ? ($user->hasCapability(Capability::DocumentsFinalize) && $projectOpen
                        ? ($readiness['ready'] ?? false ? Availability::enabled() : Availability::disabled('A-DOC-06', $readiness['reason'] ?? null))
                        : Availability::hidden())
                    : Availability::hidden(),
                'A-DOC-08' => Availability::enabled(),
                // A Surat Jalan is revised only while its delivery is Dikirim (docs/09 §4.2).
                'A-DOC-10' => $document->status === 'final' && $projectOpen && $type->code !== 'LKW' && ($type->code !== 'SJ' || $delivery?->status === 'sent')
                    ? Availability::for('A-DOC-10', $user->hasCapability(Capability::DocumentsCorrect), $openRevision === null)
                    : Availability::hidden(),
                'A-DOC-11' => $document->status === 'final' && ! in_array($type->code, ['LKW', 'SJ'], true)
                    ? Availability::for('A-DOC-11', $user->hasCapability(Capability::DocumentsCorrect), $activePayments === 0, ['n' => $activePayments])
                    : Availability::hidden(),
                'A-DOC-12' => Availability::for('A-DOC-12', $manage && $draft && $document->source_type !== 'delivery' && $type->code !== 'LKW'
                    && ! (in_array($type->code, ['INV', 'NOTA'], true) && $document->revision === 0)),
            ],
        ]);
    }

    public function update(Request $request, Document $document): RedirectResponse
    {
        if ($request->boolean('upload_signed')) {
            $upload = $request->validate([
                'signed_file' => ['required', 'file', 'max:10240'],
                'previous_file' => ['required', 'integer', 'min:0'],
                'replacement_reason' => ['nullable', 'string', 'max:500'],
            ]);
            SignedFiles::store($document, $request->user(), $request->file('signed_file'), (int) $upload['previous_file'], $upload['replacement_reason'] ?? null);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Berkas bertanda tangan tersimpan pada versi ini.']);

            return back(303);
        }
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'document_date' => ['required', 'date_format:Y-m-d'],
            'signatory_id' => ['nullable', 'integer'],
            'validity_date' => ['nullable', 'date_format:Y-m-d'],
            'profile_version' => ['nullable', 'integer', 'min:1'],
            'profile_values' => ['nullable', 'array', 'max:12'],
            'body_override' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'address' => ['nullable', 'string', 'max:1000'],
            'scope' => ['sometimes', 'array', 'max:100'],
            'scope.*' => ['integer', 'distinct'],
            'show_values' => ['sometimes', 'boolean'],
            'result' => ['nullable', Rule::in(array_keys(JointRecordSnapshot::RESULTS))],
            'result_note' => ['nullable', 'string', 'max:1000'],
            'payer' => ['sometimes', Rule::in(array_keys(ReceiptSnapshot::PAYERS))],
        ]);
        $errors = [];
        if ($document->type === 'LKW') {
            // A Lampiran has nothing of its own to edit: it follows its Kuitansi.
            throw ValidationException::withMessages(['document' => __('billing.kuitansi_follows')]);
        }
        if ($document->type === 'SJ') {
            // A Surat Jalan is dated its delivery's send date (docs/09 §4.2); it is never typed here.
            $data['document_date'] = (string) Delivery::query()->whereKey($document->source_id)->value('send_date');
            $data['document_date'] = substr($data['document_date'], 0, 10);
        }
        if (self::keepsOriginalDate($document)) {
            // BR-37: the revision of an Invoice or a Nota keeps the date of its original, so its tax version and the
            // receivable it states do not move (JOGJA-GAP-024).
            $original = Document::query()->where('lineage_id', $document->lineage_id)->where('revision', 0)->value('document_date');
            if ($data['document_date'] !== substr((string) $original, 0, 10)) {
                $errors['document_date'] = __('documents.revision_date_locked', ['type' => $document->type()->label]);
            }
        }
        if (BusinessDate::isFuture($data['document_date'])) {
            $errors['document_date'] = __('documents.future_date');
        }
        if (($data['validity_date'] ?? null) !== null && $data['validity_date'] < $data['document_date']) {
            $errors['validity_date'] = __('documents.validity_before_date');
        }
        if ($data['signatory_id'] !== null && ! CompanySignatory::query()->whereKey($data['signatory_id'])
            ->where('company_id', $document->company_id)->where('is_active', true)->exists()) {
            $errors['signatory_id'] = __('documents.signatory_invalid');
        }
        // E-04: every delivery in the scope belongs to the project and is received (A-DOC-05).
        $scope = DocumentScope::has($document->type) && array_key_exists('scope', $data)
            ? array_values(array_unique(array_map('intval', $data['scope']))) : null;
        if ($scope !== null && $scope !== [] && Delivery::query()->where('project_id', $document->project_id)->where('status', 'received')
            ->whereIn('id', $scope)->count() !== count($scope)) {
            $errors['scope'] = __('documents.scope_invalid');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $user = $request->user();

        $version = Tx::run(function () use ($document, $data, $scope, $user): int {
            DocumentDrafts::lockOpenProjectOf($document);
            /** @var Document $locked */
            $locked = Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isDraft()) {
                throw ValidationException::withMessages(['document' => __('documents.not_draft')]);
            }
            StaleVersion::check((int) $data['version'], $locked->version, $locked->editor?->name);
            $fields = [...($locked->fields ?? []), ...DocumentProfiles::validateFields($locked, $data)];
            if (array_key_exists('body_override', $data) && $locked->type !== 'LKW') {
                $fields['body_override'] = $data['body_override'];
            }
            if ($locked->type === 'PNW') {
                $fields['validity_date'] = $data['validity_date'] ?? null;
            }
            // The notes and the address of a first Surat Jalan belong to its delivery form; only a revision overrides them.
            if ($locked->type !== 'SJ' || $locked->revision > 0) {
                $notes = isset($data['notes']) ? trim($data['notes']) : '';
                $fields['notes'] = $notes === '' ? null : $notes;
            }
            if ($locked->type === 'SJ' && $locked->revision > 0) {
                $address = isset($data['address']) ? trim($data['address']) : '';
                $fields['address'] = $address === '' ? null : $address;
            }
            if ($locked->type === 'BAST') {
                $fields['show_values'] = (bool) ($data['show_values'] ?? false);
            }
            if (in_array($locked->type, ['KW', 'KWP'], true)) {
                $fields['payer'] = $data['payer'] ?? 'client';
            }
            if ($locked->type === 'BAPB') {
                // E-07 is never defaulted: it stays unset until the user chooses.
                $fields['result'] = $data['result'] ?? null;
                $note = isset($data['result_note']) ? trim($data['result_note']) : '';
                $fields['result_note'] = $fields['result'] === 'with_notes' && $note !== '' ? $note : null;
            }
            $locked->fill(['document_date' => $data['document_date'], 'signatory_id' => $data['signatory_id'], 'fields' => $fields]);
            $changes = Activity::diff($locked, ['document_date', 'signatory_id', 'fields']);
            if ($scope !== null) {
                $before = DocumentScope::ids($locked);
                sort($scope);
                if ($before !== $scope) {
                    DocumentScope::replace($locked, $scope);
                    $changes['scope'] = [$before, $scope];
                }
            }
            // The version always rises, so the preview the user finalizes is the one they saw.
            $locked->version = $locked->version + 1;
            $locked->save();
            if ($locked->type === 'KW') {
                InvoiceDocuments::syncAnnex($locked);
            }
            if ($data['document_date'] !== BusinessDate::today()) {
                $changes['document_date'] ??= [null, $data['document_date']];
            }
            Activity::log('A-DOC-05', $locked, $changes ?: null, companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);

            return $locked->version;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('documents.saved')]);
        Inertia::flash('saved', ['version' => $version]);

        return back(303);
    }

    /**
     * The deliveries a BAST or BAPB may cover (E-04): every received delivery and handover of the project, with what it
     * holds, and the final record of this type that already covers it (a warning, never a block). A delivery in the
     * scope that stopped being received stays listed so the user can take it out.
     *
     * @return array{options: list<array<string, mixed>>}
     */
    private function scopeOptions(Document $document): array
    {
        $selected = DocumentScope::ids($document);
        $deliveries = Delivery::query()->where('project_id', $document->project_id)->where(fn ($q) => $q->where('status', 'received')->orWhereIn('id', $selected))
            ->with('lines')->orderBy('send_date')->orderBy('id')->get();
        $names = ProjectItem::query()->whereIn('id', $deliveries->flatMap(fn (Delivery $d) => $d->lines->pluck('project_item_id'))->unique()->all())->pluck('name', 'id');
        $notes = Document::query()->where('type', 'SJ')->where('source_type', 'delivery')->whereIn('source_id', $deliveries->pluck('id'))
            ->where('status', 'final')->pluck('number', 'source_id');

        return ['options' => $deliveries->map(function (Delivery $d) use ($names, $notes, $document) {
            $covering = DocumentScope::finalCovering($d->id, $document->type, $document->id)->first(fn (Document $c) => $c->lineage_id !== $document->lineage_id);

            return [
                'id' => $d->id,
                'kind' => $d->kind,
                'status' => $d->status,
                'status_label' => $d->statusLabel(),
                'reference' => $d->kind === 'goods' ? (isset($notes[$d->id]) ? 'Surat Jalan '.$notes[$d->id] : 'Pengiriman '.$d->send_date->format('d-m-Y')) : 'Serah terima '.$d->send_date->format('d-m-Y'),
                'received_date' => $d->received_date?->toDateString(),
                'summary' => $d->lines->map(fn (DeliveryLine $l) => ($names[$l->project_item_id] ?? '').' × '.Quantity::format((string) $l->quantity))->implode(', '),
                'covered_by' => $covering?->printedNumber(),
            ];
        })->values()->all()];
    }

    public function destroy(Request $request, Document $document): RedirectResponse
    {
        $project = $document->project;
        DocumentDrafts::destroy($document, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-DOC-12', 'success')]);
        if ($document->source_type === 'purchase') {
            return redirect()->route('purchases.show', $document->source_id, 303);
        }

        return $project ? redirect()->route('projects.order', $project, 303) : redirect()->route('dashboard', [], 303);
    }

    /** BR-37: a revision of an Invoice or a Nota keeps the original document date. */
    private static function keepsOriginalDate(Document $document): bool
    {
        return in_array($document->type, ['INV', 'NOTA'], true) && $document->revision > 0;
    }
}
