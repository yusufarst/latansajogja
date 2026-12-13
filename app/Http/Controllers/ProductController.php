<?php

namespace App\Http\Controllers;

use App\Enums\Capability;
use App\Exceptions\StaleVersion;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\User;
use App\Support\Activity;
use App\Support\Availability;
use App\Support\Listing;
use App\Support\ProductPhotos;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** S-53 Barang & Jasa; A-MD-07 with barcodes and the photo (BR-107, BR-109, BR-110). */
class ProductController extends Controller
{
    private const PRINTABLE = '/^[\x20-\x7E]{1,64}$/';

    public function index(Request $request): Response
    {
        $status = Listing::status($request);
        $q = trim((string) $request->query('q', ''));
        $kind = (string) $request->query('kind', '');
        $sort = in_array($request->query('sort'), ['kode', 'terbaru'], true) ? (string) $request->query('sort') : 'nama';

        $query = Product::query()->with('barcodes:id,product_id,barcode');
        Listing::applyStatus($query, $status);
        if ($q !== '') {
            $like = Listing::like($q);
            $query->where(fn ($w) => $w->whereRaw('lower(name) like ?', [$like])
                ->orWhereRaw('lower(code) like ?', [$like])
                ->orWhereHas('barcodes', fn ($b) => $b->whereRaw('lower(barcode) like ?', [$like])));
        }
        if (array_key_exists($kind, Product::KINDS)) {
            $query->where('kind', $kind);
        }
        match ($sort) {
            'kode' => $query->orderByRaw('lower(code)')->orderBy('id'),
            'terbaru' => $query->orderByDesc('created_at')->orderByDesc('id'),
            default => $query->orderByRaw('lower(name)')->orderBy('id'),
        };

        $manage = $request->user()->hasCapability(Capability::MasterdataManage);

        return Inertia::render('products/index', [
            'products' => Listing::page($query, $request, fn (Product $p) => [
                ...$p->only(['id', 'kind', 'code', 'name', 'unit', 'default_price', 'track_stock', 'is_active']),
                'barcodes' => $p->barcodes->pluck('barcode')->all(),
                'thumb_url' => $p->photoUrl('thumb'),
            ]),
            'filters' => ['q' => $q, 'kind' => $kind, 'status' => $status, 'sort' => $sort],
            'kinds' => Product::KINDS,
            'canManage' => $manage,
            // A-LBL-02 *Cetak label* (S-55) needs inventory.manage; S-53 offers it only to those who have it.
            'canLabel' => $request->user()->hasCapability(Capability::InventoryManage),
            // The empty form of A-MD-07, prefilled from an unknown scanned code (IS-11): ?baru=1&kode=…
            'newProduct' => $manage && $request->boolean('baru')
                ? ['barcode' => self::cleanCode((string) $request->query('kode', ''))]
                : null,
        ]);
    }

    public function show(Request $request, Product $product): Response
    {
        $manage = $request->user()->hasCapability(Capability::MasterdataManage);
        $product->load('barcodes');

        return Inertia::render('products/show', [
            'product' => [
                ...$product->only(['id', 'kind', 'code', 'name', 'unit', 'default_price', 'specification', 'track_stock', 'is_active', 'version']),
                'barcodes' => $product->barcodes->pluck('barcode')->all(),
                'photo_url' => $product->photoUrl('full'),
                'thumb_url' => $product->photoUrl('thumb'),
                'updated_by_name' => User::query()->whereKey($product->updated_by)->value('name'),
            ],
            'kinds' => Product::KINDS,
            'availability' => [
                'A-MD-07' => Availability::for('A-MD-07', $manage),
                'A-MD-08' => $product->is_active ? Availability::for('A-MD-08', $manage) : Availability::hidden(),
                'A-MD-18' => $product->is_active ? Availability::hidden() : Availability::for('A-MD-18', $manage),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $photo = $request->hasFile('photo') ? ProductPhotos::store($request->file('photo')) : null;

        $product = $this->guardUnique(fn () => DB::transaction(function () use ($data, $photo, $request) {
            $product = Product::query()->create([
                ...collect($data)->except(['barcodes', 'remove_photo', 'photo'])->all(),
                'code' => $data['code'] ?? Product::generateCode(),
                'photo_sha256' => $photo,
                'is_active' => true,
            ]);
            foreach ($data['barcodes'] as $barcode) {
                $product->barcodes()->create(['barcode' => $barcode, 'created_by' => $request->user()->id]);
            }
            Activity::log('A-MD-07', $product, [
                'code' => [null, $product->code], 'name' => [null, $product->name], 'barcodes' => [null, $data['barcodes']],
                'photo_sha256' => [null, $photo],
            ]);

            return $product;
        }));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-MD-07.success')]);

        return to_route('products.show', $product);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validated($request, $product);
        $photo = $request->hasFile('photo') ? ProductPhotos::store($request->file('photo')) : null;

        $this->guardUnique(fn () => DB::transaction(function () use ($product, $data, $photo, $request) {
            $locked = Product::query()->whereKey($product->id)->lock('for no key update')->firstOrFail();
            StaleVersion::check((int) $data['version'], $locked->version, User::query()->whereKey($locked->updated_by)->value('name'));
            if ($locked->track_stock && ! $data['track_stock']) {
                self::assertZeroBalance($locked, $request->user());
            }
            $fields = collect($data)->except(['barcodes', 'remove_photo', 'photo', 'version'])->all();
            $fields['code'] ??= $locked->code;
            if ($photo !== null) {
                $fields['photo_sha256'] = $photo;
            } elseif ($data['remove_photo'] ?? false) {
                $fields['photo_sha256'] = null;
            }
            $locked->fill($fields);
            $changes = Activity::diff($locked, array_keys($fields));

            $before = $locked->barcodes()->pluck('barcode')->all();
            $removed = array_values(array_diff($before, $data['barcodes']));
            $added = array_values(array_diff($data['barcodes'], $before));
            ProductBarcode::query()->where('product_id', $locked->id)->whereIn('barcode', $removed)->delete();
            foreach ($added as $barcode) {
                $locked->barcodes()->create(['barcode' => $barcode, 'created_by' => $request->user()->id]);
            }
            if ($removed !== [] || $added !== []) {
                $changes['barcodes'] = [$before, $data['barcodes']];
            }
            if ($changes !== []) {
                if ($locked->isDirty()) {
                    $locked->save();
                } else {
                    // A barcode-only change still raises the version, so other open forms see it.
                    Product::query()->whereKey($locked->id)->update(['version' => DB::raw('version + 1'), 'updated_by' => $request->user()->id, 'updated_at' => now()]);
                }
                Activity::log('A-MD-07', $locked, $changes);
            }
        }));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-MD-07.success')]);

        return to_route('products.show', $product);
    }

    /**
     * BR-109: Lacak stok turns off only while the balance is zero in every company. The message names the company and the
     * quantity only for a company in the user's scope; a balance elsewhere is only said to exist (company scope, VR-02).
     */
    private static function assertZeroBalance(Product $product, User $user): void
    {
        $rows = DB::table('stock_balances')->join('companies', 'companies.id', '=', 'stock_balances.company_id')
            ->where('stock_balances.product_id', $product->id)->where('stock_balances.quantity', '<>', 0)
            ->orderBy('companies.code')->get(['stock_balances.company_id', 'stock_balances.quantity', 'companies.legal_name']);
        if ($rows->isEmpty()) {
            return;
        }
        $row = $rows->first(fn (object $r) => in_array((int) $r->company_id, $user->companyIds(), true));
        throw ValidationException::withMessages(['track_stock' => $row === null
            ? __('masterdata.track_stock_balance_elsewhere', ['barang' => $product->name])
            : __('masterdata.track_stock_balance', [
                'barang' => $product->name, 'jumlah' => rtrim(rtrim(number_format((float) $row->quantity, 3, ',', '.'), '0'), ','), 'perusahaan' => $row->legal_name,
            ])]);
    }

    /** Turns a lost race on a unique code or barcode into the same field error (BR-107). */
    private function guardUnique(callable $work): mixed
    {
        try {
            return $work();
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) !== '23505') {
                throw $e;
            }
            throw ValidationException::withMessages(['code' => __('masterdata.code_taken', ['barang' => __('errors.someone')])]);
        }
    }

    public static function cleanCode(string $code): string
    {
        return trim($code);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Product $product): array
    {
        $barcodes = array_values(array_filter(array_map(fn ($b) => self::cleanCode((string) $b), (array) $request->input('barcodes', [])), fn ($b) => $b !== ''));
        $code = self::cleanCode((string) $request->input('code', ''));
        // The form always sends its whole list; a multipart request drops an empty array, so missing means none.
        $request->merge(['barcodes' => $barcodes, 'code' => $code === '' ? null : $code]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::in(array_keys(Product::KINDS))],
            'code' => ['nullable', 'string', 'regex:'.self::PRINTABLE],
            'unit' => ['required', 'string', 'max:32'],
            'default_price' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'specification' => ['nullable', 'string', 'max:2000'],
            'track_stock' => ['required', 'boolean'],
            'barcodes' => ['array', 'max:20'],
            'barcodes.*' => ['string', 'distinct', 'regex:'.self::PRINTABLE],
            'photo' => ['nullable', 'file'],
            'remove_photo' => ['sometimes', 'boolean'],
            ...($product ? ['version' => ['required', 'integer']] : []),
        ], [
            'code.regex' => __('masterdata.code_format'),
            'barcodes.*.regex' => __('masterdata.barcode_format'),
            'barcodes.*.distinct' => __('masterdata.barcode_format'),
        ]);

        if ($data['kind'] === 'service' && $data['track_stock']) {
            throw ValidationException::withMessages(['track_stock' => __('masterdata.track_stock_service')]);
        }
        $errors = [];
        if ($data['code'] !== null && ($owner = Product::codeTaken($data['code'], $product?->id))) {
            $errors['code'] = __('masterdata.code_taken', ['barang' => $owner->name]);
        }
        foreach ($data['barcodes'] as $i => $barcode) {
            $other = ProductBarcode::query()->where('barcode', $barcode)->when($product, fn ($q) => $q->where('product_id', '<>', $product->id))->first()?->product
                ?? Product::query()->whereRaw('lower(code) = lower(?)', [$barcode])->when($product, fn ($q) => $q->whereKeyNot($product->id))->first();
            if ($other) {
                $errors["barcodes.{$i}"] = __('masterdata.barcode_taken', ['barang' => $other->name]);
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }
}
