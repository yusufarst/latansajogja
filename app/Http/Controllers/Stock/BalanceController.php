<?php

namespace App\Http\Controllers\Stock;

use App\Domain\Stock\Valuation;
use App\Enums\Capability;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Product;
use App\Models\StockRecord;
use App\Support\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S-43 *Stok* and S-44 *Kartu stok* (A-STK-08; BR-100). One row per company in scope and product with *Lacak stok*
 * (an inactive product only while its balance is not zero). Values and unit costs only with `purchases.manage`
 * (VR-03).
 */
class BalanceController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $costs = $user->can(Capability::PurchasesManage->value);
        $companyId = self::companyFilter($request);
        $q = trim((string) $request->query('q', ''));
        $belowZero = $request->boolean('minus');
        $incomplete = $request->boolean('hpp');
        $companies = $companyId > 0 ? [$companyId] : $user->companyIds();

        $query = Product::query()
            ->crossJoin('companies')
            ->leftJoin('stock_balances', fn ($j) => $j->on('stock_balances.product_id', '=', 'products.id')
                ->on('stock_balances.company_id', '=', 'companies.id'))
            ->where('products.track_stock', true)
            ->whereIn('companies.id', $companies)
            ->where(fn (Builder $w) => $w->where('products.is_active', true)->orWhere('stock_balances.quantity', '<>', 0))
            ->select([
                'products.id', 'products.code', 'products.name', 'products.unit', 'products.photo_sha256', 'products.is_active',
                'companies.id as company_id', 'companies.code as company_code',
                DB::raw('coalesce(stock_balances.quantity, 0)::numeric(14,3) as balance_quantity'),
                DB::raw('coalesce(stock_balances.value, 0) as balance_value'),
                DB::raw('coalesce(stock_balances.cost_incomplete, false) as balance_incomplete'),
            ]);
        if ($q !== '') {
            $like = Listing::like($q);
            $query->where(fn (Builder $w) => $w->whereRaw('lower(products.name) like ?', [$like])
                ->orWhereRaw('lower(products.code) like ?', [$like])
                ->orWhereExists(fn ($b) => $b->from('product_barcodes')->whereColumn('product_barcodes.product_id', 'products.id')
                    ->whereRaw('lower(product_barcodes.barcode) like ?', [$like])));
        }
        if ($belowZero) {
            $query->where('stock_balances.quantity', '<', 0);
        }
        if ($incomplete) {
            $query->where('stock_balances.cost_incomplete', true);
        }
        $query->orderBy('products.name')->orderBy('products.id')->orderBy('companies.code');

        $page = Listing::page($query, $request, fn (Product $p) => [
            'product' => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'unit' => $p->unit,
                'photo_url' => $p->photoUrl('thumb'),
                'is_active' => (bool) $p->is_active,
            ],
            'company' => ['id' => (int) $p->getAttribute('company_id'), 'code' => $p->getAttribute('company_code')],
            'quantity' => (string) $p->getAttribute('balance_quantity'),
            'value' => $costs ? (int) $p->getAttribute('balance_value') : null,
            'cost_incomplete' => (bool) $p->getAttribute('balance_incomplete'),
        ]);

        return Inertia::render('stock/index', [
            'balances' => $page,
            'filters' => ['q' => $q, 'company' => $companyId ?: null, 'minus' => $belowZero, 'hpp' => $incomplete],
            'companies' => Company::query()->whereIn('id', $user->companyIds())->orderBy('code')->get(['id', 'code', 'legal_name']),
            'canSeeCosts' => $costs,
            // Nilai stok (docs/01 §6): the sum of balance values in the filtered companies, only with purchases.manage.
            'totalValue' => $costs ? (int) DB::table('stock_balances')->whereIn('company_id', $companies)->sum('value') : null,
        ]);
    }

    public function show(Request $request, Product $product): Response
    {
        $user = $request->user();
        $costs = $user->can(Capability::PurchasesManage->value);
        abort_unless($product->track_stock || DB::table('stock_movements')->where('product_id', $product->id)->exists(), 404);

        $balances = Company::query()->whereIn('companies.id', $user->companyIds())
            ->leftJoin('stock_balances', fn ($j) => $j->on('stock_balances.company_id', '=', 'companies.id')
                ->where('stock_balances.product_id', '=', $product->id))
            ->orderBy('companies.code')
            ->get(['companies.id', 'companies.code', 'companies.legal_name',
                DB::raw('coalesce(stock_balances.quantity, 0)::numeric(14,3) as quantity'), DB::raw('coalesce(stock_balances.value, 0) as value'),
                'stock_balances.last_cost', DB::raw('coalesce(stock_balances.cost_incomplete, false) as cost_incomplete')]);
        abort_if($balances->isEmpty(), 404);
        $companyId = (int) $request->query('company', 0);
        if (! $balances->contains('id', $companyId)) {
            $companyId = (int) ($user->company_filter_id && $balances->contains('id', $user->company_filter_id)
                ? $user->company_filter_id
                : ($balances->first(fn ($b) => (float) $b->quantity !== 0.0)->id ?? $balances->first()->id));
        }

        // Time order with a running quantity (T-STK-01); the window runs over the whole ledger before paging.
        $movements = DB::query()->fromSub(
            DB::table('stock_movements as m')
                ->leftJoin('stock_record_lines as l', 'l.id', '=', 'm.stock_record_line_id')
                ->leftJoin('stock_records as r', 'r.id', '=', 'l.stock_record_id')
                ->leftJoin('projects as p', 'p.id', '=', 'm.project_id')
                ->where('m.company_id', $companyId)->where('m.product_id', $product->id)
                ->select(['m.id', 'm.occurred_at', 'm.business_date', 'm.kind', 'm.quantity', 'm.value', 'm.cost_incomplete',
                    'r.id as record_id', 'r.number as record_number', 'p.id as project_id', 'p.number as project_number',
                    DB::raw('sum(m.quantity) over (order by m.occurred_at, m.id) as running')]),
            'card')->orderBy('occurred_at')->orderBy('id');
        $total = (clone $movements)->count();
        $lastPage = max(1, (int) ceil($total / Listing::PER_PAGE));
        $pageNumber = min($lastPage, max(1, (int) $request->query('page', $lastPage)));
        $rows = $movements->forPage($pageNumber, Listing::PER_PAGE)->get();
        $offset = ($pageNumber - 1) * Listing::PER_PAGE;

        $balance = $balances->firstWhere('id', $companyId);

        return Inertia::render('stock/show', [
            'product' => [
                'id' => $product->id, 'code' => $product->code, 'name' => $product->name, 'unit' => $product->unit,
                'photo_url' => $product->photoUrl('thumb'), 'photo_full_url' => $product->photoUrl('full'), 'track_stock' => (bool) $product->track_stock, 'is_active' => (bool) $product->is_active,
            ],
            'company' => $companyId,
            'balances' => $balances->map(fn ($b) => [
                'company' => ['id' => $b->id, 'code' => $b->code, 'legal_name' => $b->legal_name],
                'quantity' => (string) $b->quantity,
                'value' => $costs ? (int) $b->value : null,
                'average_cost' => $costs ? Valuation::average((string) $b->quantity, (int) $b->value) : null,
                'last_cost' => $costs && $b->last_cost !== null ? (int) $b->last_cost : null,
                'cost_incomplete' => (bool) $b->cost_incomplete,
            ])->values(),
            'balance' => $balance ? ['quantity' => (string) $balance->quantity] : null,
            'movements' => [
                'data' => $rows->values()->map(fn ($m, $i) => [
                    'id' => (int) $m->id,
                    'no' => $offset + $i + 1,
                    'business_date' => (string) $m->business_date,
                    'occurred_at' => (string) $m->occurred_at,
                    'kind' => $m->kind,
                    'kind_label' => __('stock.kinds.'.$m->kind),
                    'quantity' => (string) $m->quantity,
                    'running' => (string) $m->running,
                    'value' => $costs ? (int) $m->value : null,
                    'cost_incomplete' => (bool) $m->cost_incomplete,
                    'record' => $m->record_id ? ['id' => (int) $m->record_id, 'number' => $m->record_number] : null,
                    'project' => $m->project_id ? ['id' => (int) $m->project_id, 'number' => $m->project_number] : null,
                ])->all(),
                'meta' => [
                    'from' => $total === 0 ? null : $offset + 1,
                    'to' => $total === 0 ? null : $offset + $rows->count(),
                    'total' => $total,
                    'current_page' => $pageNumber,
                    'last_page' => $lastPage,
                ],
            ],
            'canSeeCosts' => $costs,
            'recordTypes' => StockRecord::TYPE_LABELS,
        ]);
    }

    /** The `company` query parameter when it is in scope, else the user's company filter, else 0 (all). */
    public static function companyFilter(Request $request): int
    {
        $user = $request->user();
        $ids = $user->companyIds();
        $id = (int) $request->query('company', (string) ($user->company_filter_id ?? 0));

        return in_array($id, $ids, true) ? $id : 0;
    }
}
