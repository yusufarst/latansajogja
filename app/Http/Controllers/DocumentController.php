<?php

namespace App\Http\Controllers;

use App\Domain\Documents\DocumentDrafts;
use App\Domain\Documents\DocumentPdf;
use App\Domain\Documents\DocumentType;
use App\Domain\Documents\DriftDetector;
use App\Domain\Numbering\DocumentNumber;
use App\Enums\Capability;
use App\Exceptions\StaleVersion;
use App\Models\CompanySignatory;
use App\Models\Delivery;
use App\Models\Document;
use App\Models\Project;
use App\Models\Purchase;
use App\Support\Activity;
use App\Support\Availability;
use App\Support\BusinessDate;
use App\Support\Copy;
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
    public function store(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(DocumentType::codes())],
            'client_uuid' => ['required', 'uuid'],
        ]);
        [$document, $created] = DocumentDrafts::create($project, $data['type'], $data['client_uuid'], $request->user());

        unset($created);

        return redirect()->route('documents.show', $document, 303);
    }

    public function show(Request $request, Document $document): Response
    {
        $user = $request->user();
        $document->load(['project:id,number,title,company_id,status', 'company:id,code,legal_name', 'finalizer:id,name', 'editor:id,name']);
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
                    'validity_date' => $document->fields['validity_date'] ?? null,
                    // A Surat Jalan shows what it prints: the revision's own entry, else the delivery's.
                    'notes' => $delivery && $document->revision > 0 && ! array_key_exists('notes', $document->fields ?? [])
                        ? $delivery->notes : ($document->fields['notes'] ?? null),
                    'address' => $delivery && ! array_key_exists('address', $document->fields ?? [])
                        ? $delivery->address : ($document->fields['address'] ?? null),
                ],
                'finalized_at' => $document->finalized_at?->toIso8601String(),
                'finalized_by_name' => $document->finalizer?->name,
                'voided_at' => $document->voided_at?->toIso8601String(),
                'void_reason' => $document->void_reason,
                'page_count' => $document->page_count,
                'drift' => DriftDetector::drifted($document),
                'updated_by_name' => $document->editor?->name,
                'file_name' => DocumentPdf::fileName($document),
                'preview_url' => route('documents.preview', ['document' => $document, 'v' => $document->version], false),
                'download_url' => route('documents.download', $document, false),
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
                : ($document->project ? ['label' => $document->project->number, 'href' => route($document->source_type === 'delivery' ? 'projects.deliveries' : 'projects.order', $document->project, false)] : null),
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
            'availability' => [
                'A-DOC-05' => Availability::for('A-DOC-05', $manage && $draft && $projectOpen),
                'A-DOC-06' => $draft
                    ? ($user->hasCapability(Capability::DocumentsFinalize) && $projectOpen
                        ? ($readiness['ready'] ?? false ? Availability::enabled() : Availability::disabled('A-DOC-06', $readiness['reason'] ?? null))
                        : Availability::hidden())
                    : Availability::hidden(),
                'A-DOC-08' => Availability::enabled(),
                // A Surat Jalan is revised only while its delivery is Dikirim (docs/09 §4.2).
                'A-DOC-10' => $document->status === 'final' && $type->code !== 'LKW' && ($type->code !== 'SJ' || $delivery?->status === 'sent')
                    ? Availability::for('A-DOC-10', $user->hasCapability(Capability::DocumentsCorrect), $openRevision === null)
                    : Availability::hidden(),
                'A-DOC-11' => $document->status === 'final' && ! in_array($type->code, ['LKW', 'SJ'], true)
                    ? Availability::for('A-DOC-11', $user->hasCapability(Capability::DocumentsCorrect))
                    : Availability::hidden(),
                'A-DOC-12' => Availability::for('A-DOC-12', $manage && $draft && ! in_array($document->source_type, ['invoice', 'delivery'], true)),
            ],
        ]);
    }

    public function update(Request $request, Document $document): RedirectResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'document_date' => ['required', 'date_format:Y-m-d'],
            'signatory_id' => ['nullable', 'integer'],
            'validity_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'address' => ['nullable', 'string', 'max:1000'],
        ]);
        $errors = [];
        if ($document->type === 'SJ') {
            // A Surat Jalan is dated its delivery's send date (docs/09 §4.2); it is never typed here.
            $data['document_date'] = (string) Delivery::query()->whereKey($document->source_id)->value('send_date');
            $data['document_date'] = substr($data['document_date'], 0, 10);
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
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $user = $request->user();

        $version = Tx::run(function () use ($document, $data, $user): int {
            /** @var Document $locked */
            $locked = Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isDraft()) {
                throw ValidationException::withMessages(['document' => __('documents.not_draft')]);
            }
            StaleVersion::check((int) $data['version'], $locked->version, $locked->editor?->name);
            $fields = $locked->fields ?? [];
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
            $locked->fill(['document_date' => $data['document_date'], 'signatory_id' => $data['signatory_id'], 'fields' => $fields]);
            $changes = Activity::diff($locked, ['document_date', 'signatory_id', 'fields']);
            // The version always rises, so the preview the user finalizes is the one they saw.
            $locked->version = $locked->version + 1;
            $locked->save();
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
}
