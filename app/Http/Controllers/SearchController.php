<?php

namespace App\Http\Controllers;

use App\Domain\Documents\DocumentType;
use App\Enums\Capability;
use App\Models\Client;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Project;
use App\Models\StockRecord;
use App\Models\Supplier;
use App\Support\CompanyFilter;
use App\Support\Listing;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A-SRCH-01 *Cari* (Pencarian cepat): grouped records for a query of 2–100 characters, at most 5 per group with a *Lihat semua*
 * link when there are more, in the order projects, documents, stock records, invoices, clients, suppliers, products. Company-owned
 * records come only from the user's company scope narrowed by the company filter (SC-03); stock records need
 * `inventory.manage` like their pages, and a PO needs `purchases.manage`. Terms are bound parameters with `%`, `_` and `\`
 * escaped. A product whose barcode or code equals the query exactly comes first (`match`), which is how a scanned code opens it.
 * The navigation and action groups are the client's own (the menu the role may open); the route never changes anything.
 */
class SearchController extends Controller
{
    public const PER_GROUP = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $q = trim((string) ($data['q'] ?? ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['q' => $q, 'groups' => []]);
        }
        $user = $request->user();
        $companyIds = CompanyFilter::ids($request);
        $like = Listing::like($q);

        $groups = [
            $this->projects($companyIds, $like, $q),
            $this->documents($user, $companyIds, $like, $q),
            $user->hasCapability(Capability::InventoryManage) ? $this->stockRecords($companyIds, $like, $q) : null,
            $this->invoices($companyIds, $like, $q),
            $this->clients($like, $q),
            $this->suppliers($like, $q),
            $this->products($q, $like),
        ];

        return response()->json(['q' => $q, 'groups' => array_values(array_filter($groups, fn (?array $g) => $g !== null && $g['results'] !== []))]);
    }

    /**
     * @param  list<int>  $companyIds
     * @return array<string, mixed>
     */
    private function projects(array $companyIds, string $like, string $q): array
    {
        $rows = Project::query()->whereIn('projects.company_id', $companyIds)->with(['company:id,code', 'client:id,name'])
            ->where(fn (Builder $w) => $w->whereRaw('lower(projects.number) like ?', [$like])->orWhereRaw('lower(projects.title) like ?', [$like])
                ->orWhereExists(fn ($c) => $c->select(DB::raw(1))->from('clients as c')->whereColumn('c.id', 'projects.client_id')->whereRaw('lower(c.name) like ?', [$like])))
            ->orderByDesc('projects.created_at')->orderByDesc('projects.id')->limit(self::PER_GROUP + 1)->get();

        return $this->group('projects', 'Proyek', $rows->map(fn (Project $p) => [
            'id' => $p->id,
            'title' => $p->number.' · '.$p->title,
            'subtitle' => implode(' · ', [$p->client->name, $p->company->code, $p->status->label()]),
            'href' => route('projects.show', $p, false),
        ])->all(), route('projects.index', ['q' => $q, 'status' => 'semua'], false), 'Semua proyek');
    }

    /**
     * @param  list<int>  $companyIds
     * @return array<string, mixed>
     */
    private function documents($user, array $companyIds, string $like, string $q): array
    {
        $rows = Document::query()->visibleTo($user)->whereIn('documents.company_id', $companyIds)
            ->leftJoin('projects as p', 'p.id', '=', 'documents.project_id')
            ->select('documents.*', 'p.number as project_number')
            ->where(fn (Builder $w) => $w->whereRaw('lower(documents.number) like ?', [$like])->orWhereRaw('lower(p.number) like ?', [$like]))
            ->orderByDesc('documents.document_date')->orderByDesc('documents.id')->limit(self::PER_GROUP + 1)->get();

        return $this->group('documents', 'Dokumen', $rows->map(fn (Document $d) => [
            'id' => $d->id,
            'title' => $d->printedNumber() ?? DocumentType::of($d->type)->label.' (draf)',
            'subtitle' => implode(' · ', array_filter([DocumentType::of($d->type)->label, $d->getAttribute('project_number'), Document::STATUS_LABELS[$d->status]])),
            'href' => route('documents.show', $d, false),
        ])->all(), route('documents.index', ['q' => $q], false), 'Semua dokumen');
    }

    /**
     * @param  list<int>  $companyIds
     * @return array<string, mixed>
     */
    private function stockRecords(array $companyIds, string $like, string $q): array
    {
        $rows = StockRecord::query()->whereIn('stock_records.company_id', $companyIds)->with('company:id,code')
            ->whereNotNull('stock_records.number')->whereRaw('lower(stock_records.number) like ?', [$like])
            ->orderByDesc('stock_records.record_date')->orderByDesc('stock_records.id')->limit(self::PER_GROUP + 1)->get();

        return $this->group('stock-records', 'Riwayat stok', $rows->map(fn (StockRecord $r) => [
            'id' => $r->id,
            'title' => (string) $r->number,
            'subtitle' => implode(' · ', [$r->typeLabel(), $r->company->code, $r->statusLabel()]),
            'href' => route('stock.records.show', $r, false),
        ])->all(), route('stock.records.index', ['q' => $q], false), 'Semua riwayat stok');
    }

    /**
     * @param  list<int>  $companyIds
     * @return array<string, mixed>
     */
    private function invoices(array $companyIds, string $like, string $q): array
    {
        $rows = Invoice::query()->whereIn('invoices.company_id', $companyIds)
            ->join('projects as p', 'p.id', '=', 'invoices.project_id')->join('clients as c', 'c.id', '=', 'p.client_id')
            ->select('invoices.*', 'p.number as project_number', 'c.name as client_name')
            ->where(fn (Builder $w) => $w->whereRaw('lower(c.name) like ?', [$like])->orWhereRaw('lower(p.number) like ?', [$like])
                ->orWhereExists(fn ($d) => $d->select(DB::raw(1))->from('documents as d')->whereColumn('d.source_id', 'invoices.id')
                    ->where('d.source_type', 'invoice')->whereIn('d.type', ['INV', 'NOTA'])->whereRaw('lower(d.number) like ?', [$like])))
            ->orderByDesc('invoices.id')->limit(self::PER_GROUP + 1)->get();
        $numbers = $rows->isEmpty() ? [] : Document::query()->where('source_type', 'invoice')->whereIn('source_id', $rows->pluck('id'))
            ->whereIn('type', ['INV', 'NOTA'])->whereNotNull('number')->orderBy('id')->pluck('number', 'source_id')->all();

        return $this->group('invoices', 'Tagihan', $rows->map(fn (Invoice $i) => [
            'id' => $i->id,
            'title' => isset($numbers[$i->id]) ? $i->label().' · '.$numbers[$i->id] : $i->label(),
            'subtitle' => implode(' · ', [$i->getAttribute('client_name'), $i->getAttribute('project_number'), $i->billingLabel()]),
            'href' => route('projects.billing', $i->project_id, false),
        ])->all(), route('invoices.index', ['q' => $q], false), 'Semua tagihan');
    }

    /** @return array<string, mixed> */
    private function clients(string $like, string $q): array
    {
        $rows = Client::query()->whereRaw('lower(name) like ?', [$like])->orderByDesc('is_active')->orderByRaw('lower(name)')->limit(self::PER_GROUP + 1)->get(['id', 'name', 'city', 'is_active']);

        return $this->group('clients', 'Klien', $rows->map(fn (Client $c) => [
            'id' => $c->id,
            'title' => $c->name,
            'subtitle' => implode(' · ', array_filter([$c->city, $c->is_active ? null : 'Nonaktif'])),
            'href' => route('clients.show', $c, false),
        ])->all(), route('clients.index', ['q' => $q], false), 'Semua klien');
    }

    /** @return array<string, mixed> */
    private function suppliers(string $like, string $q): array
    {
        $rows = Supplier::query()->whereRaw('lower(name) like ?', [$like])->orderByDesc('is_active')->orderByRaw('lower(name)')->limit(self::PER_GROUP + 1)->get(['id', 'name', 'city', 'is_active']);

        return $this->group('suppliers', 'Supplier', $rows->map(fn (Supplier $s) => [
            'id' => $s->id,
            'title' => $s->name,
            'subtitle' => implode(' · ', array_filter([$s->city, $s->is_active ? null : 'Nonaktif'])),
            'href' => route('suppliers.show', $s, false),
        ])->all(), route('suppliers.index', ['q' => $q], false), 'Semua supplier');
    }

    /**
     * Products by name, code or barcode; an exact barcode or code match first (IS-07, BR-107: never fuzzy for a scan).
     *
     * @return array<string, mixed>
     */
    private function products(string $q, string $like): array
    {
        $rows = Product::query()->with('barcodes:id,product_id,barcode')
            ->where(fn (Builder $w) => $w->whereRaw('lower(products.name) like ?', [$like])->orWhereRaw('lower(products.code) like ?', [$like])
                ->orWhereExists(fn ($b) => $b->select(DB::raw(1))->from('product_barcodes as b')->whereColumn('b.product_id', 'products.id')->whereRaw('lower(b.barcode) like ?', [$like])))
            ->orderByRaw('case when lower(products.code) = lower(?) or exists (select 1 from product_barcodes x where x.product_id = products.id and x.barcode = ?) then 0 else 1 end', [$q, $q])
            ->orderByDesc('products.is_active')->orderByRaw('lower(products.name)')->limit(self::PER_GROUP + 1)->get();

        return $this->group('products', 'Barang & Jasa', $rows->map(function (Product $p) use ($q) {
            $match = $p->barcodes->contains('barcode', $q) ? 'barcode' : (strcasecmp($p->code, $q) === 0 ? 'code' : null);

            return [
                'id' => $p->id,
                'title' => $p->name,
                'subtitle' => implode(' · ', array_filter([$p->code, $p->is_active ? null : 'Nonaktif'])),
                'href' => route('products.show', $p, false),
                'thumb_url' => $p->photoUrl('thumb'),
                'match' => $match,
            ];
        })->all(), route('products.index', ['q' => $q, 'status' => 'semua'], false), 'Semua barang & jasa');
    }

    /**
     * At most 5 results; a sixth row only proves there are more, and turns into the *Lihat semua* link.
     *
     * @param  list<array<string, mixed>>  $results
     * @return array<string, mixed>
     */
    private function group(string $key, string $label, array $results, string $href, string $page): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'results' => array_slice($results, 0, self::PER_GROUP),
            'more' => count($results) > self::PER_GROUP ? ['label' => "Lihat semua di {$page}", 'href' => $href] : null,
        ];
    }
}
