<?php

namespace App\Models;

use App\Domain\Documents\DocumentType;
use App\Domain\Numbering\DocumentNumber;
use App\Enums\Capability;
use App\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One version of a generated document (docs/03-DATABASE.md §3.6). A draft stores only its own fields; everything
 * else is read live from its source when the snapshot is built (BR-30). Final rows are frozen by a trigger (BR-32).
 * Company-owned: it binds only inside the user's company scope (out of scope = 404).
 *
 * @property Carbon $document_date
 * @property array<string, mixed> $fields
 * @property array<string, mixed>|null $snapshot
 */
class Document extends Model
{
    use HasVersion;

    public const STATUS_LABELS = ['draft' => 'Draf', 'final' => 'Final', 'revised' => 'Direvisi', 'void' => 'Batal'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'document_date' => 'date:Y-m-d',
            'fields' => 'array',
            'snapshot' => 'array',
            'finalized_at' => 'datetime',
            'voided_at' => 'datetime',
            'version' => 'integer',
            'revision' => 'integer',
            'sequence' => 'integer',
            'issue_year' => 'integer',
            'page_count' => 'integer',
            'template_version' => 'integer',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<CompanySignatory, $this> */
    public function signatory(): BelongsTo
    {
        return $this->belongsTo(CompanySignatory::class);
    }

    /** @return BelongsTo<User, $this> */
    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** All versions of this document, newest first. @return HasMany<Document, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(self::class, 'lineage_id', 'lineage_id')->orderByDesc('revision');
    }

    public function type(): DocumentType
    {
        return DocumentType::of($this->type);
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    /** The number as printed, with "(Revisi n)" for a revision (BR-37); null for a first draft. */
    public function printedNumber(): ?string
    {
        return $this->number !== null ? DocumentNumber::printed($this->number, $this->revision) : null;
    }

    /**
     * Company scope; a PO also needs `purchases.manage`, because it prints purchase prices (VR-03).
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn('documents.company_id', $user->companyIds());
        if (! $user->hasCapability(Capability::PurchasesManage)) {
            $query->where('documents.type', '<>', 'PO');
        }
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        $user = auth()->user();

        return $user instanceof User
            ? self::query()->visibleTo($user)->where($field ?? 'id', $value)->first()
            : null;
    }
}
