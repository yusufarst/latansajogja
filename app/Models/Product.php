<?php

namespace App\Models;

use App\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** A catalogue item, goods or a service, shared by all companies (A-MD-07…A-MD-14, BR-107…BR-110). */
class Product extends Model
{
    use HasFactory, HasVersion;

    public const KINDS = ['goods' => 'Barang', 'service' => 'Jasa'];

    protected $guarded = ['id', 'version', 'updated_by', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'track_stock' => 'boolean',
            'default_price' => 'integer',
            'version' => 'integer',
        ];
    }

    /** @return HasMany<ProductBarcode, $this> */
    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class)->orderBy('id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** BR-107: `P` + 6 digits from `product_code_seq`, skipping a value already used as a code or barcode. */
    public static function generateCode(): string
    {
        do {
            $next = (int) DB::selectOne("select nextval('product_code_seq') as v")->v;
            $code = sprintf('P%06d', $next);
        } while (self::codeTaken($code));

        return $code;
    }

    /** Whether a code is used as a product code or a barcode (case-insensitive, BR-107). */
    public static function codeTaken(string $code, ?int $exceptProductId = null): ?self
    {
        $byCode = self::query()->whereRaw('lower(code) = lower(?)', [$code])
            ->when($exceptProductId, fn ($q) => $q->whereKeyNot($exceptProductId))->first();
        if ($byCode) {
            return $byCode;
        }
        $barcode = ProductBarcode::query()->whereRaw('lower(barcode) = lower(?)', [$code])
            ->when($exceptProductId, fn ($q) => $q->where('product_id', '<>', $exceptProductId))->first();

        return $barcode?->product;
    }

    /** The URL of a photo size (A-MD-11); the hash in `v` makes it immutable. */
    public function photoUrl(string $size): ?string
    {
        return $this->photo_sha256 === null ? null : "/products/{$this->id}/photo/{$size}?v={$this->photo_sha256}";
    }
}
