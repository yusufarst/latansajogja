<?php

namespace App\Http\Controllers;

use App\Domain\Attachments\ProjectUploads;
use App\Domain\Billing\TaxEvidence;
use App\Models\Attachment;
use App\Models\Project;
use App\Models\User;
use App\Support\Activity;
use App\Support\BusinessDate;
use App\Support\Copy;
use App\Support\Tx;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A-DOC-14 *Unggah dokumen*, A-DOC-15 *Lihat unggahan* and A-DOC-16 *Hapus unggahan* (T-ATT-01). An upload binds only
 * inside the user's company scope (404 outside it) and is served privately with a sandbox policy, never cached. The proof
 * of a supplier payment or a project cost needs `purchases.manage` as well (VR-03), else it is a 404 too.
 */
class AttachmentController extends Controller
{
    public function store(Request $request, Project $project): RedirectResponse|JsonResponse
    {
        if ($project->status->value === 'cancelled') {
            throw ValidationException::withMessages(['file' => __('projects.closed')]);
        }
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Attachment::PROJECT_KINDS))],
            'file' => ['required', 'file'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'invoice_id' => ['nullable', 'integer', 'min:1', 'prohibited_unless:kind,faktur_pajak'],
            'replace_tax' => ['nullable', 'boolean'],
            'reference_date' => ['nullable', 'date_format:Y-m-d'],
        ], ['file.required' => __('uploads.refused'), 'file.file' => __('uploads.refused')]);
        if (($data['reference_date'] ?? null) !== null && BusinessDate::isFuture($data['reference_date'])) {
            throw ValidationException::withMessages(['reference_date' => __('projects.future_date')]);
        }
        $user = $request->user();
        // The number and date belong to the client's own documents; for any other kind they are not stored.
        $reference = in_array($data['kind'], Attachment::REFERENCED_KINDS, true)
            ? ['reference_number' => $data['reference_number'] ?? null, 'reference_date' => $data['reference_date'] ?? null]
            : [];

        $attachment = isset($data['invoice_id'])
            ? TaxEvidence::attach($project, (int) $data['invoice_id'], $user, $request->file('file'), $data['reference_number'] ?? null, $request->boolean('replace_tax'))
            : Tx::run(fn () => ProjectUploads::store($project, $request->file('file'), $data['kind'], $user, $reference));
        $message = Copy::action('A-DOC-14', 'success', ['nama file' => $attachment->original_name]);

        // From a dialog the file is attached without leaving it (A-DOC-14).
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['attachment' => self::present($attachment), 'message' => $message], 201);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back(303);
    }

    public function show(Attachment $attachment): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($attachment->path), 404);
        $inline = in_array($attachment->mime, ['application/pdf', 'image/png', 'image/jpeg', 'image/webp'], true);

        return $disk->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
            'Cache-Control' => 'private, no-store',
        ], $inline ? 'inline' : 'attachment');
    }

    public function destroy(Request $request, Attachment $attachment): RedirectResponse
    {
        // Company documents are removed in Pengaturan › Perusahaan (A-CO-11).
        abort_if($attachment->project_id === null, 404);
        if (($proof = $attachment->proofOf()) !== null) {
            throw ValidationException::withMessages(['attachment' => Copy::action('A-DOC-16', 'disabled_reason', ['pembayaran/penerimaan' => $proof])]);
        }
        $user = $request->user();
        Tx::run(function () use ($attachment, $user): void {
            $locked = Attachment::query()->whereKey($attachment->id)->lockForUpdate()->firstOrFail();
            Activity::log('A-DOC-16', $locked, ['file' => [$locked->original_name, null], 'sha256' => [$locked->sha256, null], 'kind' => [$locked->kind, null]],
                companyId: $locked->company_id, projectId: $locked->project_id, userId: $user->id);
            $locked->delete();
        });
        Storage::disk('local')->delete($attachment->path);
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-DOC-16', 'success')]);

        return back(303);
    }

    /** @return array<string, mixed> */
    public static function present(Attachment $a): array
    {
        return [
            'id' => $a->id,
            'kind' => $a->kind,
            'kind_label' => $a->kindLabel(),
            'name' => $a->original_name,
            'mime' => $a->mime,
            'size_bytes' => $a->size_bytes,
            'reference_number' => $a->reference_number,
            'reference_date' => $a->reference_date?->toDateString(),
            'created_at' => $a->created_at?->toIso8601String(),
            'uploaded_by_name' => $a->uploader?->name,
            'url' => route('attachments.show', $a, false),
            'proof_of' => $a->proofOf(),
            // Internal purchase evidence: listed only with `purchases.manage`, never part of the client's pack.
            'internal' => (bool) ($a->is_internal ?? false),
        ];
    }

    /**
     * The uploads of a project as S-24 and S-28 list them, newest first, without the files the user may not open.
     *
     * @return list<array<string, mixed>>
     */
    public static function listFor(Project $project, User $user): array
    {
        return Attachment::query()->withInternal()->visibleTo($user)->where('attachments.project_id', $project->id)
            ->with('uploader:id,name')->orderByDesc('attachments.created_at')->orderByDesc('attachments.id')->get()
            ->map(fn (Attachment $a) => self::present($a))->values()->all();
    }
}
