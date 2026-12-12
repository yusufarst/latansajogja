<?php

namespace App\Models;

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

    protected $guarded = ['id', 'created_at'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'reference_date' => 'date:Y-m-d'];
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

    /** Company documents bind inside the user's company scope (SC-04). */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        $user = auth()->user();

        return $user instanceof User
            ? self::query()->whereIn('company_id', $user->companyIds())->where($field ?? 'id', $value)->first()
            : null;
    }
}
