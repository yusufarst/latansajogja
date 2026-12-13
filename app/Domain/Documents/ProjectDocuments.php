<?php

namespace App\Domain\Documents;

use App\Domain\Billing\BillingFigures;
use App\Domain\Billing\InvoiceBalances;
use App\Enums\Capability;
use App\Http\Controllers\AttachmentController;
use App\Models\Attachment;
use App\Models\ClientContact;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Project;
use App\Models\User;
use App\Support\Availability;
use App\Support\BusinessDate;
use App\Support\Copy;
use Illuminate\Support\Collection;

/**
 * The payload of S-28 *Dokumen proyek* (docs/04 §8.6): one row per document of the project with its readiness and its
 * next action or the reason it has none, the rows of ticked types that do not exist yet, the facts of *Data untuk
 * dokumen*, the pack with its presets, the uploads and the ZIP. Readiness vocabulary: *Belum dibuat*, *Perlu {sumber}*,
 * *Draf · Kurang n data*, *Draf · Siap*, *Final*, *Direvisi*, *Batal*.
 */
final class ProjectDocuments
{
    /** Documents per bulk request (A-DOC-07). */
    public const BULK_MAX = 10;

    /** What a type is made from, for a row without a document: the *Perlu {sumber}* text. */
    private const SOURCE = [
        'PNW' => 'barang dan harga', 'SJ' => 'pengiriman', 'BAST' => 'pengiriman diterima', 'BAPB' => 'pengiriman diterima',
        'INV' => 'tagihan', 'NOTA' => 'tagihan', 'KW' => 'tagihan', 'KWP' => 'pembayaran', 'LKW' => 'kuitansi', 'SPP' => 'tagihan', 'PO' => 'pembelian',
    ];

    private const NOTE = [
        'PNW' => 'Dibuat dari barang dan harga', 'SJ' => 'Dibuat dari pengiriman', 'BAST' => 'Dibuat dari pengiriman yang diterima',
        'BAPB' => 'Dibuat dari pengiriman yang diterima', 'INV' => 'Dibuat dari tagihan', 'NOTA' => 'Dibuat dari tagihan',
        'KW' => 'Dibuat dari tagihan', 'KWP' => 'Dibuat dari pembayaran yang diterima', 'LKW' => 'Mengikuti Kuitansi', 'SPP' => 'Dibuat dari tagihan', 'PO' => 'Dibuat dari pembelian',
    ];

    /** The number the *Dokumen proyek* link shows: the documents of the project that are drafts or final. */
    public static function count(Project $project, User $user): int
    {
        return (int) Document::query()->visibleTo($user)->where('documents.project_id', $project->id)
            ->whereIn('documents.status', ['draft', 'final'])->distinct()->count('documents.lineage_id');
    }

    /** The current final version of every document of the project the user can see: what the ZIP carries. */
    public static function finals(Project $project, User $user): Collection
    {
        return Document::query()->visibleTo($user)->where('documents.project_id', $project->id)->where('documents.status', 'final')
            ->orderBy('documents.id')->get();
    }

    /** @return array<string, mixed> */
    public static function for(Project $project, User $user): array
    {
        $manage = $user->hasCapability(Capability::ProjectsManage);
        $billing = $user->hasCapability(Capability::BillingManage);
        $finalize = $user->hasCapability(Capability::DocumentsFinalize);
        $purchases = $user->hasCapability(Capability::PurchasesManage);
        $open = $project->status->value !== 'cancelled';
        $project->loadMissing(['client', 'company']);

        $facts = ProjectFacts::of($project);
        $saved = is_array($project->pack);
        $current = DocumentPack::current($project);
        $ticked = $saved ? $current['types'] : [];
        $itemCount = $project->items()->count();
        $received = DocumentScope::received($project->id);
        $hasGoods = $project->items()->where('kind', 'goods')->exists();

        $documents = Document::query()->visibleTo($user)->where('documents.project_id', $project->id)->orderBy('documents.id')->get();
        $lineages = $documents->groupBy('lineage_id')->map(function (Collection $versions) {
            $representative = $versions->firstWhere('status', 'draft') ?? $versions->firstWhere('status', 'final') ?? $versions->sortByDesc('revision')->first();

            return ['document' => $representative, 'final' => $versions->firstWhere('status', 'final')];
        })->values();

        // S11: the invoices of the project; the documents that hang on them name their invoice (Termin 1, Penuh, …).
        $invoices = Invoice::query()->where('project_id', $project->id)->orderBy('id')->get()->keyBy('id');
        $kuitansiInvoice = $documents->where('type', 'KW')->mapWithKeys(fn (Document $d) => [$d->id => (int) $d->source_id]);
        // A Kuitansi Pembayaran names the invoice of its payment.
        $paymentInvoice = $documents->where('type', 'KWP')->isEmpty() ? collect()
            : Payment::query()->where('project_id', $project->id)->pluck('invoice_id', 'id');
        $contextOf = function (Document $d) use ($invoices, $kuitansiInvoice, $paymentInvoice): ?string {
            $invoiceId = match ($d->source_type) {
                'invoice' => (int) $d->source_id,
                'kuitansi' => $kuitansiInvoice[$d->source_id] ?? null,
                'payment' => $paymentInvoice[$d->source_id] ?? null,
                default => null,
            };

            return $invoiceId === null ? null : $invoices->get($invoiceId)?->label();
        };
        $rows = [];
        $readyCount = 0;
        $draftTypes = [];
        foreach (DocumentType::codes() as $code) {
            if ($code === 'PO' && ! $purchases) {
                continue;
            }
            $kind = DocumentType::of($code);
            $ofType = $lineages->filter(fn (array $l) => $l['document']->type === $code)->sortBy(fn (array $l) => $l['document']->id)->values();
            foreach ($ofType as $lineage) {
                /** @var Document $document */
                $document = $lineage['document'];
                $row = self::documentRow($document, $lineage['final'], $kind, $finalize && $open);
                $row['context'] = $contextOf($document);
                if ($document->status === 'draft') {
                    $draftTypes[] = $code;
                    $readyCount += $row['document']['ready'] ? 1 : 0;
                }
                $rows[] = $row;
            }
            if (in_array($code, $ticked, true) && in_array($code, ['INV', 'NOTA', 'KW', 'LKW', 'SPP'], true)) {
                // S11: Invoice, Nota, Kuitansi, Lampiran and SPP wait for their invoice, one row per invoice for a Kuitansi and an SPP.
                foreach (self::invoicePlaceholders($code, $kind, $ofType, $project, $invoices, $documents, ['manage' => $manage && $open, 'billing' => $billing && $open]) as $placeholder) {
                    $rows[] = $placeholder;
                }
            } elseif (in_array($code, $ticked, true) && $code === 'KWP') {
                // JOGJA-GAP-021: one row per active payment with cash that has no live receipt yet.
                foreach (self::receiptPlaceholders($kind, $project, $invoices, $documents, $billing && $open) as $placeholder) {
                    $rows[] = $placeholder;
                }
            } elseif (in_array($code, $ticked, true) && self::needsPlaceholder($code, $ofType, $project)) {
                $rows[] = self::placeholder($code, $kind, $project, $itemCount, $hasGoods, $received->isNotEmpty(), $manage && $open, $purchases);
            }
        }

        $finals = self::finals($project, $user);
        $missingFacts = [];
        foreach (array_unique([...$ticked, ...$draftTypes]) as $code) {
            foreach (ProjectFacts::missing($code, $facts) as $key) {
                $missingFacts[$key]['key'] = $key;
                $missingFacts[$key]['label'] = ProjectFacts::FIELDS[$key]['label'];
                $missingFacts[$key]['documents'][] = $code;
            }
        }

        $selectable = collect($rows)->filter(fn (array $r) => $r['document'] !== null && $r['document']['selectable'])->count();
        $requiredUploads = self::requiredUploads($project, $saved ? $current['uploads'] : []);
        $zipUploads = collect($requiredUploads)->sum('count');

        return [
            'rows' => $rows,
            'type_labels' => collect(DocumentType::codes())->mapWithKeys(fn (string $c) => [$c => DocumentType::of($c)->title])->all(),
            'summary' => [
                'drafts' => collect($rows)->filter(fn (array $r) => $r['document'] !== null && $r['document']['status'] === 'draft')->count(),
                'ready' => $readyCount,
                'final' => $finals->count(),
                'missing_facts' => array_values($missingFacts),
                // What the pack still misses: the same list as the pack checks of *Selesaikan proyek* and rule 11 on Beranda.
                'pack_missing' => array_map(fn (array $m) => ['key' => $m['key'], 'label' => $m['label']], PackCompleteness::missing($project)),
            ],
            'facts' => self::factsView($project, $facts, $user),
            'pack' => self::packView($project, $current, $saved, $purchases),
            'uploads' => [
                'attachments' => Attachment::query()->where('project_id', $project->id)->with('uploader:id,name')
                    ->orderByDesc('created_at')->orderByDesc('id')->get()->map(fn (Attachment $a) => AttachmentController::present($a))->values()->all(),
                'kinds' => Attachment::PROJECT_KINDS,
                'referenced_kinds' => Attachment::REFERENCED_KINDS,
                'required' => $requiredUploads,
            ],
            'zip' => [
                'href' => route('projects.documents.zip', $project, false),
                'enabled' => $finals->isNotEmpty(),
                'reason' => $finals->isNotEmpty() ? null : Copy::action('A-DOC-09', 'disabled_reason'),
                'documents' => $finals->count(),
                'uploads' => (int) $zipUploads,
            ],
            'bulk_max' => self::BULK_MAX,
            'availability' => [
                'A-PRJ-06' => Availability::for('A-PRJ-06', $manage && $open),
                'A-DOC-01' => Availability::for('A-DOC-01', $manage && $open),
                'A-DOC-07' => $finalize && $open ? ($selectable > 0 ? Availability::enabled() : Availability::disabled('A-DOC-07')) : Availability::hidden(),
                'A-DOC-09' => Availability::for('A-DOC-09', true, $finals->isNotEmpty()),
                'A-DOC-14' => Availability::for('A-DOC-14', $manage && $open),
                'A-DOC-16' => Availability::for('A-DOC-16', $manage),
            ],
            'today' => BusinessDate::today(),
        ];
    }

    /**
     * One row of an existing document: the draft (or the open revision) when there is one, else the current final, else
     * the last version.
     *
     * @return array<string, mixed>
     */
    private static function documentRow(Document $document, ?Document $final, DocumentType $kind, bool $canFinalize): array
    {
        $draft = $document->status === 'draft';
        $ready = null;
        $missing = [];
        $reason = null;
        $factsMissing = [];
        $warnings = [];
        // A Lampiran follows its Kuitansi: it is finalized with it, so it has no readiness or selection of its own.
        if ($draft && $kind->isBuilt() && $kind->code !== 'LKW') {
            $builder = $kind->builder();
            $readiness = $builder->readiness($document, $builder->build($document));
            $ready = $readiness->ready();
            $missing = $readiness->missing();
            $reason = $readiness->reason();
            $warnings = array_column($readiness->warnings, 'label');
            foreach ($readiness->checks as $check) {
                if (! $check['ok'] && is_string($check['field']) && str_starts_with($check['field'], 'facts.')) {
                    $factsMissing[] = substr($check['field'], 6);
                }
            }
        }
        $state = match ($document->status) {
            'draft' => $kind->code === 'LKW' ? 'Draf · Mengikuti Kuitansi' : ($ready ? 'Draf · Siap' : 'Draf · Kurang '.count($missing).' data'),
            default => Document::STATUS_LABELS[$document->status],
        };

        return [
            'key' => 'doc-'.$document->id,
            'type' => $kind->code,
            'label' => $kind->title,
            'state_label' => $state,
            'document' => [
                'id' => $document->id,
                'status' => $document->status,
                'status_label' => Document::STATUS_LABELS[$document->status],
                'number' => $document->printedNumber(),
                'date' => $document->document_date->toDateString(),
                'revision' => $document->revision,
                'version' => $document->version,
                'href' => route('documents.show', $document, false),
                'download_url' => $draft ? null : route('documents.download', $document, false),
                'drift' => $document->status === 'final' && DriftDetector::drifted($document),
                'ready' => $ready,
                'missing' => $missing,
                'missing_count' => count($missing),
                'reason' => $reason,
                'warnings' => $warnings,
                'facts_missing' => array_values(array_unique($factsMissing)),
                'selectable' => $canFinalize && $draft && $ready === true,
                // While a revision is open, the version in force stays downloadable.
                'final_number' => $draft && $final !== null ? $final->printedNumber() : null,
                'final_download_url' => $draft && $final !== null ? route('documents.download', $final, false) : null,
            ],
            'create' => null,
        ];
    }

    /**
     * Whether a ticked type still needs a row of its own: it has no document, or (BAST and BAPB, any number per
     * project) it has no open draft while received deliveries are not covered by a final record yet.
     *
     * @param  Collection<int, array{document: Document, final: Document|null}>  $ofType
     */
    private static function needsPlaceholder(string $code, Collection $ofType, Project $project): bool
    {
        if ($ofType->contains(fn (array $l) => $l['document']->status === 'draft')) {
            return false;
        }
        if ($ofType->contains(fn (array $l) => $l['document']->status !== 'void')) {
            return DocumentScope::has($code) && DocumentScope::defaultFor($project->id, $code) !== [];
        }

        return true;
    }

    /**
     * A row for a ticked type without a document: *Belum dibuat* with the action that creates it when its source
     * exists, otherwise *Perlu {sumber}* with the reason and where the source is made.
     *
     * @return array<string, mixed>
     */
    private static function placeholder(string $code, DocumentType $kind, Project $project, int $itemCount, bool $hasGoods, bool $hasReceived, bool $manage, bool $purchases): array
    {
        $title = $kind->title;
        $create = ['label' => Copy::action('A-DOC-02', 'label', ['jenis dokumen' => $title]), 'type' => null, 'href' => null, 'availability' => Availability::hidden(), 'link_label' => null];
        $state = 'Belum dibuat';
        $note = self::NOTE[$code];

        switch ($code) {
            case 'PNW':
                $create['type'] = 'PNW';
                $create['availability'] = Availability::for('A-DOC-02', $manage, $itemCount > 0, ['sumber' => 'Barang dan harga', 'aksi pembuat sumber' => 'Isi barang dan harga terlebih dahulu']);
                if ($itemCount === 0) {
                    $state = 'Perlu barang dan harga';
                    $create['href'] = route('projects.items', $project, false);
                    $create['link_label'] = 'Isi barang';
                }
                break;
            case 'BAST':
            case 'BAPB':
                $create['type'] = $code;
                $uncovered = count(DocumentScope::defaultFor($project->id, $code));
                $create['availability'] = Availability::for('A-DOC-02', $manage, $hasReceived, ['sumber' => 'Pengiriman yang sudah diterima', 'aksi pembuat sumber' => 'Konfirmasi penerimaan terlebih dahulu']);
                if (! $hasReceived) {
                    $state = 'Perlu pengiriman diterima';
                    $create['href'] = route('projects.deliveries', $project, false);
                    $create['link_label'] = 'Buka pengiriman';
                } elseif ($uncovered > 0) {
                    $note = $uncovered.' pengiriman belum tercakup';
                }
                break;
            case 'SJ':
                $state = 'Perlu pengiriman';
                $create['label'] = 'Buat Surat Jalan';
                $running = $project->status->value === 'active';
                $create['availability'] = $hasGoods && $manage
                    ? ($running ? Availability::enabled() : Availability::disabled('A-DLV-01', 'Catat pesanan klien terlebih dahulu.'))
                    : ($manage ? Availability::disabled('A-DLV-01', 'Proyek ini belum punya barang yang dikirim.') : Availability::hidden());
                $create['href'] = $running && $hasGoods && $manage ? route('projects.deliveries.create', $project, false) : route('projects.deliveries', $project, false);
                break;
            case 'PO':
                $state = 'Perlu pembelian';
                $create['label'] = 'Buat pembelian';
                $create['availability'] = $purchases ? Availability::enabled() : Availability::hidden();
                $create['href'] = route('purchases.create', ['project' => $project->id], false);
                break;
            default:
                // Invoice-bound types never reach here: see invoicePlaceholders().
                $state = 'Perlu '.self::SOURCE[$code];
        }

        return [
            'key' => 'missing-'.$code,
            'type' => $code,
            'label' => $title,
            'state_label' => $state,
            'note' => $note,
            'document' => null,
            'create' => [...$create, 'availability' => $create['availability']->jsonSerialize()],
        ];
    }

    /**
     * The rows of Invoice, Nota, Kuitansi, Lampiran and SPP that still wait for something (S11):
     * - INV and NOTA wait for an invoice: *Perlu tagihan* with *Buat tagihan*, which opens the invoice form of S-26;
     * - KW and SPP get one row per final invoice that has none yet (*Buat Kuitansi*, *Buat Surat Permintaan Pembayaran*),
     *   or *Perlu tagihan* while no invoice is final;
     * - LKW waits for its Kuitansi and is made with it.
     *
     * @param  Collection<int, array{document: Document, final: Document|null}>  $ofType
     * @param  Collection<int, Invoice>  $invoices
     * @param  Collection<int, Document>  $documents
     * @param  array{manage: bool, billing: bool}  $can
     * @return list<array<string, mixed>>
     */
    private static function invoicePlaceholders(string $code, DocumentType $kind, Collection $ofType, Project $project, Collection $invoices, Collection $documents, array $can): array
    {
        $title = $kind->title;
        $base = fn (string $key, string $state, ?string $note, array $create): array => [
            'key' => $key, 'type' => $code, 'label' => $title, 'state_label' => $state, 'note' => $note, 'document' => null, 'create' => $create,
        ];
        $none = fn (): array => ['label' => '', 'type' => null, 'source_id' => null, 'href' => null, 'availability' => Availability::hidden()->jsonSerialize(), 'link_label' => null];
        $stage = route('projects.billing', $project, false);
        $running = $project->status->value === 'active';
        $live = fn (string $type) => $documents->where('type', $type)->filter(fn (Document $d) => $d->status !== 'void' && $d->status !== 'revised');

        if ($code === 'INV' || $code === 'NOTA') {
            // One invoice document of either layout answers the row; a project without invoices shows it once per ticked type.
            if ($documents->whereIn('type', ['INV', 'NOTA'])->contains(fn (Document $d) => $d->status !== 'void')) {
                return [];
            }
            $open = $running && BillingFigures::remaining($project) > 0;
            $availability = ! $can['billing'] ? Availability::hidden()
                : ($open ? Availability::enabled() : Availability::disabled('A-INV-01', $running ? null : __('billing.project_not_running')));

            return [$base('missing-'.$code, 'Perlu tagihan', self::NOTE[$code], [
                ...$none(), 'label' => Copy::action('A-INV-01', 'label'), 'href' => route('projects.billing', ['project' => $project, 'buat' => 1], false),
                'availability' => $availability->jsonSerialize(), 'link_label' => 'Buka tagihan',
            ])];
        }

        if ($code === 'LKW') {
            if ($documents->where('type', 'KW')->contains(fn (Document $d) => $d->status !== 'void')) {
                return [];
            }

            return [$base('missing-LKW', 'Perlu kuitansi', self::NOTE['LKW'], [
                ...$none(), 'label' => 'Buat Lampiran Kuitansi',
                'availability' => ($can['manage'] ? Availability::disabled('A-DOC-02', null, ['sumber' => 'Kuitansi', 'aksi pembuat sumber' => 'Buat Kuitansi terlebih dahulu']) : Availability::hidden())->jsonSerialize(),
            ])];
        }

        // KW and SPP: every final invoice without a live document of the type.
        $finals = $invoices->where('status', 'final');
        $rows = [];
        foreach ($finals as $invoice) {
            if ($live($code)->contains(fn (Document $d) => (int) $d->source_id === $invoice->id)) {
                continue;
            }
            // An SPP asks for what is left to pay: an invoice with nothing left needs none (PackCompleteness agrees).
            if ($code === 'SPP' && InvoiceBalances::remaining($invoice) <= 0) {
                continue;
            }
            $availability = ! $can['manage'] ? Availability::hidden() : Availability::enabled();
            $rows[] = [...$base('missing-'.$code.'-'.$invoice->id, 'Belum dibuat', 'Dibuat dari tagihan', [
                ...$none(), 'label' => Copy::action('A-DOC-02', 'label', ['jenis dokumen' => $title]), 'type' => $code, 'source_id' => $invoice->id,
                'availability' => $availability->jsonSerialize(),
            ]), 'context' => $invoice->label()];
        }
        if ($rows === [] && $finals->isEmpty() && ! $live($code)->isNotEmpty()) {
            $rows[] = $base('missing-'.$code, 'Perlu tagihan', self::NOTE[$code], [
                ...$none(), 'label' => Copy::action('A-DOC-02', 'label', ['jenis dokumen' => $title]),
                'availability' => ($can['manage'] ? Availability::disabled('A-DOC-02', null, ['sumber' => 'Invoice final', 'aksi pembuat sumber' => 'Finalkan invoice terlebih dahulu']) : Availability::hidden())->jsonSerialize(),
                'href' => $stage, 'link_label' => 'Buka tagihan',
            ]);
        }

        return $rows;
    }

    /**
     * The rows of a ticked Kuitansi Pembayaran that still wait (JOGJA-GAP-021): one *Belum dibuat* row per active payment
     * with cash that has no draft or final receipt, which opens *Tagihan & Pembayaran* where the receipt is made beside
     * its payment; while no such payment exists a single *Perlu pembayaran* row says what it waits for. PackCompleteness
     * names the same payments, so S-28, S-27 and the next steps agree.
     *
     * @param  Collection<int, Invoice>  $invoices
     * @param  Collection<int, Document>  $documents
     * @return list<array<string, mixed>>
     */
    private static function receiptPlaceholders(DocumentType $kind, Project $project, Collection $invoices, Collection $documents, bool $billing): array
    {
        $link = fn (string $label) => [
            'label' => $label, 'type' => null, 'source_id' => null, 'href' => route('projects.billing', $project, false),
            'availability' => ($billing ? Availability::enabled() : Availability::hidden())->jsonSerialize(), 'link_label' => null,
        ];
        $payments = Payment::query()->where('project_id', $project->id)->where('status', 'active')->where('cash_amount', '>', 0)
            ->orderBy('received_date')->orderBy('id')->get()->filter(fn (Payment $p) => $invoices->get($p->invoice_id)?->status === 'final');
        $live = $documents->where('type', 'KWP')->filter(fn (Document $d) => in_array($d->status, ['draft', 'final'], true))
            ->pluck('source_id')->map(fn ($v) => (int) $v)->all();
        $rows = [];
        foreach ($payments as $payment) {
            if (in_array($payment->id, $live, true)) {
                continue;
            }
            $invoice = $invoices->get($payment->invoice_id);
            $rows[] = [
                'key' => 'missing-KWP-'.$payment->id, 'type' => 'KWP', 'label' => $kind->title, 'state_label' => 'Belum dibuat',
                'note' => self::NOTE['KWP'], 'document' => null, 'create' => $link('Buka tagihan'),
                'context' => PackCompleteness::describe($invoice, $payment),
            ];
        }
        if ($rows === [] && $payments->isEmpty() && $live === []) {
            $rows[] = [
                'key' => 'missing-KWP', 'type' => 'KWP', 'label' => $kind->title, 'state_label' => 'Perlu pembayaran',
                'note' => self::NOTE['KWP'], 'document' => null, 'create' => $link('Buka tagihan'),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    private static function factsView(Project $project, array $facts, User $user): array
    {
        $fields = [];
        foreach (ProjectFacts::FIELDS as $key => $field) {
            $fields[$key] = [
                'id' => $field['id'],
                'label' => $field['label'],
                'used_by' => $field['used_by'],
                'required_by' => array_keys(array_filter(['BAST' => 1, 'BAPB' => 1], fn ($_, string $type) => array_key_exists($key, ProjectFacts::requiredFor($type)), ARRAY_FILTER_USE_BOTH)),
            ];
        }
        $contacts = ClientContact::query()->where('client_id', $project->client_id)->where('is_active', true)->orderBy('name')->get()
            ->map(fn (ClientContact $c) => ['id' => $c->id, 'name' => $c->name, 'position' => $c->position, 'nip' => $c->nip, 'roles' => $c->roles])->values()->all();

        return [
            'values' => $facts,
            'version' => $project->version,
            'fields' => $fields,
            'contacts' => $contacts,
            'can_save_contacts' => $user->hasCapability(Capability::MasterdataManage),
            'siplah' => $project->channel === 'siplah',
            'max_team' => ProjectFacts::MAX_TEAM,
            'order' => $project->hasClientOrder() ? [
                'kind_label' => Project::ORDER_KINDS[$project->client_order_kind] ?? $project->client_order_kind,
                'number' => $project->client_order_number,
                'date' => $project->client_order_date?->toDateString(),
            ] : null,
            'order_href' => route('projects.order', $project, false),
        ];
    }

    /**
     * @param  array{types: list<string>, uploads: list<string>, preset: string|null, source: string}  $current
     * @return array<string, mixed>
     */
    private static function packView(Project $project, array $current, bool $saved, bool $purchases): array
    {
        $groups = [];
        foreach (DocumentPack::GROUPS as $key => $group) {
            if ($key === 'purchase' && ! $purchases) {
                continue;
            }
            $groups[] = [
                'key' => $key,
                'label' => $group['label'],
                'types' => array_map(fn (string $code) => ['code' => $code, 'label' => DocumentType::of($code)->title, 'note' => self::NOTE[$code]], $group['types']),
            ];
        }
        $labels = DocumentPack::uploadLabels();
        $upload = fn (array $kinds) => array_map(fn (string $kind) => ['kind' => $kind, 'label' => $labels[$kind]], $kinds);

        return [
            'saved' => $saved,
            'current' => $current,
            'presets' => collect(DocumentPack::presets($project))->map(fn (array $p, string $id) => ['id' => $id, ...$p])->values()->all(),
            'groups' => $groups,
            'uploads' => [
                ['key' => 'project', 'label' => 'Dokumen dari klien dan lampiran', 'kinds' => $upload(array_keys(Attachment::PROJECT_KINDS))],
                ['key' => 'company', 'label' => 'Dokumen perusahaan (dari Pengaturan)', 'kinds' => $upload(array_keys(Attachment::COMPANY_KINDS))],
            ],
            'remember' => true,
        ];
    }

    /**
     * The uploads the pack requires, each with how many files exist: project kinds from this project, company kinds
     * from the issuing company (uploaded once in Pengaturan and reused by every pack, docs/09 §1).
     *
     * @param  list<string>  $kinds
     * @return list<array{kind: string, label: string, scope: string, count: int}>
     */
    public static function requiredUploads(Project $project, array $kinds): array
    {
        $labels = DocumentPack::uploadLabels();
        $out = [];
        foreach ($kinds as $kind) {
            $company = array_key_exists($kind, Attachment::COMPANY_KINDS);
            $count = Attachment::query()->where('company_id', $project->company_id)->where('kind', $kind)
                ->when($company, fn ($q) => $q->whereNull('project_id'), fn ($q) => $q->where('project_id', $project->id))->count();
            $out[] = ['kind' => $kind, 'label' => $labels[$kind], 'scope' => $company ? 'company' : 'project', 'count' => $count];
        }

        return $out;
    }
}
