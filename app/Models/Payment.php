<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A payment on a final invoice (docs/03-DATABASE.md §3.7; BR-70–BR-74). It is a fact: never edited, only voided with a
 * reason (a trigger allows nothing else). Company-owned: out of scope = 404.
 *
 * @property int $id
 * @property int $company_id
 * @property int $project_id
 * @property int $invoice_id
 * @property Carbon $received_date
 * @property int $cash_amount
 * @property string $method
 * @property int|null $bank_account_id
 * @property string|null $reference
 * @property int|null $proof_attachment_id
 * @property bool $overpayment_confirmed
 * @property string $status
 */
class Payment extends Model
{
    public const UPDATED_AT = null;

    public const METHOD_LABELS = [
        'transfer' => 'Transfer',
        'tunai' => 'Tunai',
        'cek_giro' => 'Cek/Giro',
        'virtual_account' => 'Virtual account',
        'lainnya' => 'Lainnya',
    ];

    /** BR-72 in the order of the form; `penghapusan` is the owner's write-off (A-PAY-03), never offered in the payment form. */
    public const DEDUCTION_LABELS = [
        'ppn_dipungut' => 'PPN dipungut',
        'pph_22' => 'PPh 22',
        'pph_23' => 'PPh 23',
        'pph_4_2' => 'PPh 4(2) final',
        'pph_lain' => 'PPh lainnya',
        'fee_marketplace' => 'Fee SIPLAH/marketplace',
        'biaya_bank' => 'Biaya bank/admin',
        'pembulatan' => 'Pembulatan',
        'penghapusan' => 'Penghapusan piutang',
        'lainnya' => 'Lainnya',
    ];

    protected $guarded = ['id', 'company_id', 'project_id', 'invoice_id', 'client_uuid', 'created_by', 'created_at'];

    protected function casts(): array
    {
        return [
            'received_date' => 'date:Y-m-d',
            'cash_amount' => 'integer',
            'overpayment_confirmed' => 'boolean',
            'voided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<CompanyBankAccount, $this> */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(CompanyBankAccount::class, 'bank_account_id');
    }

    /** @return BelongsTo<Attachment, $this> */
    public function proof(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'proof_attachment_id');
    }

    /** @return HasMany<PaymentDeduction, $this> */
    public function deductions(): HasMany
    {
        return $this->hasMany(PaymentDeduction::class)->orderBy('id');
    }

    /** Cash plus every deduction (BR-70). */
    public function settled(): int
    {
        return $this->cash_amount + (int) $this->deductions->sum('amount');
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn('payments.company_id', $user->companyIds());
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        $user = auth()->user();

        return $user instanceof User
            ? self::query()->visibleTo($user)->where($field ?? 'id', $value)->first()
            : null;
    }
}
