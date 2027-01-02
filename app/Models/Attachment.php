<?php

namespace App\Models;

use App\Enums\Capability;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * An uploaded file (docs/03 §3.6): company documents (S3) and project uploads (S7).
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $project_id
 * @property string $kind
 * @property string $original_name
 * @property string $path
 * @property string $mime
 * @property int $size_bytes
 * @property string $sha256
 * @property bool|null $is_internal Only on rows read through {@see scopeWithInternal()}.
 */
class Attachment extends Model
{
    public const UPDATED_AT = null;

    public const COMPANY_KINDS = ['npwp' => 'NPWP', 'nib' => 'NIB', 'dokumen_perusahaan' => 'Dokumen perusahaan lain'];

    /** Project uploads (BR-39, docs/09 §1): documents from clients and third parties, never generated. */
    public const PROJECT_KINDS = [
        'pesanan_klien' => 'Pesanan klien',
        'hps' => 'HPS',
        'faktur_pajak' => 'Faktur pajak',
        'bukti_transfer' => 'Bukti transfer / rekening koran',
        'sj_bertanda_tangan' => 'Surat Jalan bertanda tangan',
        'foto_serah_terima' => 'Foto serah terima',
        'lainnya' => 'Dokumen lain',
    ];

    /** Kinds that carry the client's document number and date. */
    public const REFERENCED_KINDS = ['pesanan_klien', 'hps'];

    /**
     * Internal purchase evidence (VR-03): the proof of a supplier payment (BR-81) or of an other project cost (BR-82). A
     * deleted cost (A-PUR-09) leaves its file without a link; it stays recognisable because only a cost proof is a
     * *Dokumen lain* with a reference date (A-DOC-14 stores one for {@see REFERENCED_KINDS} only).
     */
    private const INTERNAL = <<<'SQL'
        (exists (select 1 from purchase_payments ip where ip.proof_attachment_id = attachments.id)
            or exists (select 1 from project_costs ic where ic.proof_attachment_id = attachments.id)
            or (attachments.kind = 'lainnya' and attachments.project_id is not null and attachments.reference_date is not null))
        SQL;

    protected $guarded = ['id', 'created_at'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'reference_date' => 'date:Y-m-d', 'is_internal' => 'boolean'];
    }

    /**
     * The files this user may open: inside the company scope, and internal purchase evidence only with `purchases.manage`
     * (VR-03), like the PO documents.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn('attachments.company_id', $user->companyIds());
        if (! $user->hasCapability(Capability::PurchasesManage)) {
            $query->whereRaw('not '.self::INTERNAL);
        }
    }

    /**
     * The files that may go to the client (the pack, its counts and its ZIP): never internal purchase evidence, whoever asks.
     *
     * @param  Builder<self>  $query
     */
    public function scopeClientFacing(Builder $query): void
    {
        $query->whereRaw('not '.self::INTERNAL);
    }

    /** @param  Builder<self>  $query */
    public function scopeWithInternal(Builder $query): void
    {
        $query->select('attachments.*')->selectRaw(self::INTERNAL.' as is_internal');
    }

    public function kindLabel(): string
    {
        return self::PROJECT_KINDS[$this->kind] ?? self::COMPANY_KINDS[$this->kind] ?? $this->kind;
    }

    /**
     * What this file proves, when it is the proof of an active payment or a delivery receipt (A-DOC-16); such a
     * file is not deletable. Payments (S11) and receipt confirmations (S9) add their checks here.
     */
    public function proofOf(): ?string
    {
        if ($this->kind === 'faktur_pajak' && DB::table('invoice_tax_files')->where('attachment_id', $this->id)->exists()) {
            return 'faktur pajak';
        }
        // S9: the photo of a receipt confirmation or a service handover (a delivery row keeps pointing at it, even a
        // cancelled one, so it is never deleted).
        if (DB::table('deliveries')->where('receipt_attachment_id', $this->id)->exists()) {
            return 'penerimaan';
        }
        // S11: the proof of a payment, voided ones included: a payment is a fact and its proof stays (BR-73).
        if (DB::table('payments')->where('proof_attachment_id', $this->id)->exists()) {
            return 'pembayaran';
        }
        // S17: the proof of a supplier payment (kept with a voided one, BR-81) or of an other project cost (BR-82).
        if (DB::table('purchase_payments')->where('proof_attachment_id', $this->id)->exists()) {
            return 'pembayaran';
        }
        if (DB::table('project_costs')->where('proof_attachment_id', $this->id)->exists()) {
            return 'biaya';
        }

        return null;
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Files bind inside what the user may open (SC-04, VR-03): anything else is a 404, for viewing and for deleting. */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        $user = auth()->user();

        return $user instanceof User
            ? self::query()->visibleTo($user)->where($field ?? 'id', $value)->first()
            : null;
    }
}
