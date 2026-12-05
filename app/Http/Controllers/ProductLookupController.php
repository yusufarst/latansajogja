<?php

namespace App\Http\Controllers;

use App\Enums\Capability;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Project;
use App\Support\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A-MD-09 Cari atau pindai barang. A scanned `code` matches the exact barcode, then the exact product code; never a
 * fuzzy match (IS-07, IS-13). Typed `q` (at least 2 characters) lists up to 20 active candidates.
 */
class ProductLookupController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required_without:q', 'nullable', 'string', 'max:64'],
            'q' => ['required_without:code', 'nullable', 'string', 'min:2', 'max:100'],
            'project' => ['nullable', 'integer'],
        ]);
        // S-23 asks with its project: each result then carries the last selling price to that project's client.
        $project = isset($data['project'])
            ? Project::query()->visibleTo($request->user())->whereKey($data['project'])->first()
            : null;

        // The last price paid appears only with purchases.manage (VR-03, docs/04 §8.5).
        $buyer = $request->user()->hasCapability(Capability::PurchasesManage);

        if (($data['code'] ?? null) !== null) {
            $code = trim($data['code']);
            $product = ProductBarcode::query()->where('barcode', $code)->first()?->product
                ?? Product::query()->whereRaw('lower(code) = lower(?)', [$code])->first();

            $match = $product ? self::result($product->load('barcodes')) : null;
            if ($match !== null && $project !== null) {
                $match['last_price_to_client'] = self::lastPrices($project, [$product->id])[$product->id] ?? null;
            }
            if ($match !== null && $buyer) {
                $match['last_purchase_price'] = self::lastPurchasePrices([$product->id])[$product->id] ?? null;
            }

            return response()->json(['code' => $code, 'match' => $match]);
        }

        $like = Listing::like($data['q']);
        $results = Product::query()->active()->with('barcodes')
            ->where(fn ($w) => $w->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(code) like ?', [$like])
                ->orWhereHas('barcodes', fn ($b) => $b->whereRaw('lower(barcode) like ?', [$like])))
            ->orderByRaw('lower(name)')->limit(20)->get();

        $last = $project ? self::lastPrices($project, $results->pluck('id')->all()) : [];
        $bought = $buyer ? self::lastPurchasePrices($results->pluck('id')->all()) : [];

        return response()->json(['results' => $results->map(fn (Product $p) => [
            ...self::result($p),
            ...($project ? ['last_price_to_client' => $last[$p->id] ?? null] : []),
            ...($buyer ? ['last_purchase_price' => $bought[$p->id] ?? null] : []),
        ])->values()]);
    }

    /**
     * The unit price of each product on the most recent other project of the same client, within the user's scope.
     *
     * @param  list<int>  $productIds
     * @return array<int, int>
     */
    public static function lastPrices(Project $project, array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        $rows = DB::table('project_items as i')
            ->join('projects as p', 'p.id', '=', 'i.project_id')
            ->where('p.client_id', $project->client_id)
            ->where('p.id', '<>', $project->id)
            ->whereIn('p.company_id', auth()->user()?->companyIds() ?? [])
            ->where('p.status', '<>', 'cancelled')
            ->whereIn('i.product_id', $productIds)
            ->orderBy('i.product_id')->orderByDesc('p.created_at')->orderByDesc('p.id')
            ->selectRaw('distinct on (i.product_id) i.product_id, i.unit_price')
            ->get();

        return $rows->mapWithKeys(fn ($r) => [(int) $r->product_id => (int) $r->unit_price])->all();
    }

    /**
     * The unit price of each product on the most recent purchase that is not cancelled, within the user's scope.
     *
     * @param  list<int>  $productIds
     * @return array<int, int>
     */
    public static function lastPurchasePrices(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return DB::table('purchase_lines as l')
            ->join('purchases as p', 'p.id', '=', 'l.purchase_id')
            ->whereIn('p.company_id', auth()->user()?->companyIds() ?? [])
            ->where('p.status', '<>', 'cancelled')
            ->whereIn('l.product_id', $productIds)
            ->orderBy('l.product_id')->orderByDesc('p.order_date')->orderByDesc('p.id')
            ->selectRaw('distinct on (l.product_id) l.product_id, l.unit_price')
            ->get()->mapWithKeys(fn ($r) => [(int) $r->product_id => (int) $r->unit_price])->all();
    }

    /** @return array<string, mixed> */
    public static function result(Product $product): array
    {
        return [
            ...$product->only(['id', 'kind', 'code', 'name', 'unit', 'default_price', 'track_stock', 'is_active']),
            'barcodes' => $product->barcodes->pluck('barcode')->all(),
            'thumb_url' => $product->photoUrl('thumb'),
        ];
    }
}
