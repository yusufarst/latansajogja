<?php

namespace Database\Seeders;

use App\Domain\Billing\InvoiceBalances;
use App\Domain\Deliveries\DeliveryProgress;
use App\Domain\Stock\Receiving;
use App\Models\Client;
use App\Models\Company;
use App\Models\Delivery;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Support\BusinessDate;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Plays the history of one synthetic project through the application's own routes (via {@see ShowcaseClient}), each event at its
 * own date: the clock is moved to the event (Carbon test time, which also moves `BusinessDate::today()`), so the project, document,
 * stock and payment dates, the numbers and the activity log read as if the work had been done then. Nothing is inserted directly:
 * the app validates every step, so a flow it refuses stops the seeder with the app's own message.
 *
 * A blueprint's `ev` is a comma separated list of events, `op[:arg…][@gap]`, in order. `gap` is the number of days since the
 * previous event (each operation has a default, scaled by the blueprint's `pace`); `ago` is how many days ago the last event
 * happens, so the whole history is laid out backwards from it and always ends in the past.
 */
final class ShowcaseScenario
{
    /** Default days since the previous event, per operation. */
    private const GAPS = [
        'pnw' => 1, 'revise' => 6, 'void' => 3, 'order' => 6, 'facts' => 0, 'buy' => 2, 'receive' => 5, 'deliver' => 3, 'received' => 2,
        'handover' => 4, 'return' => 5, 'cancel_delivery' => 1, 'bast' => 0, 'bapb' => 1, 'invoice' => 2, 'bill' => 1, 'kw' => 0, 'spp' => 0,
        'pay' => 26, 'voidpay' => 3, 'writeoff' => 12, 'complete' => 2, 'completenote' => 2, 'reopen' => 20, 'cancel' => 3, 'pack' => 0,
    ];

    /** @var array<string, int> Events already placed per day, to give each its own minute. */
    private array $clock = [];

    /** @var array<int, string> Products whose units carry a serial number on the delivery note. */
    private const SERIAL = ['laptop_i5', 'laptop_r5', 'pc_i3', 'tablet10', 'printer_laser', 'printer_mfp', 'proyektor', 'monitor22'];

    public int $events = 0;

    /** The real business date of the run, read once: `BusinessDate::today()` follows the travelled clock afterwards. */
    private readonly string $base;

    /**
     * @param  array<string, User>  $users
     * @param  array<string, Company>  $companies
     * @param  array<string, Client>  $clients
     * @param  array<string, Supplier>  $suppliers
     * @param  array<string, Product>  $products
     * @param  array<string, array<string, mixed>>  $clientData
     * @param  array<string, array<string, mixed>>  $productData
     */
    public function __construct(
        private readonly ShowcaseClient $app,
        private readonly array $users,
        private readonly array $companies,
        private readonly array $clients,
        private readonly array $suppliers,
        private readonly array $products,
        private readonly array $clientData,
        private readonly array $productData,
    ) {
        $this->base = BusinessDate::today();
    }

    /**
     * The dated events of every blueprint.
     *
     * @param  list<array<string, mixed>>  $blueprints
     * @return list<array{ago: int, project: int, step: int, label: string, run: \Closure}>
     */
    public function plan(array $blueprints): array
    {
        $plan = [];
        foreach ($blueprints as $index => $bp) {
            $run = new ShowcaseRun($index, $bp, $this->workers($bp['co']));
            $steps = [['create', [], 0]];
            $seen = [];
            $pace = (float) ($bp['pace'] ?? 1.0);
            foreach (array_filter(array_map('trim', explode(',', (string) ($bp['ev'] ?? '')))) as $token) {
                [$spec, $gap] = array_pad(explode('@', $token, 2), 2, null);
                $parts = explode(':', $spec);
                $op = array_shift($parts);
                if (! isset(self::GAPS[$op])) {
                    throw new RuntimeException("Showcase blueprint {$index}: unknown event {$op}.");
                }
                $days = $gap !== null ? (int) $gap : (int) round(self::GAPS[$op] * $pace * (($seen[$op] ?? 0) > 0 && in_array($op, ['deliver', 'pay'], true) ? 0.8 : 1));
                $seen[$op] = ($seen[$op] ?? 0) + 1;
                $steps[] = [$op, $parts, $days];
            }
            $ago = (int) ($bp['ago'] ?? 5) + array_sum(array_column($steps, 2));
            foreach ($steps as $k => [$op, $args, $days]) {
                $ago -= $days;
                $plan[] = ['ago' => $ago, 'project' => $index, 'step' => $k, 'label' => $op, 'run' => fn () => $this->execute($run, $op, $args)];
            }
        }

        return $plan;
    }

    /** Sets the clock to `$ago` days before today, a few minutes after the previous event of that day. */
    public function travelTo(int $ago): string
    {
        $date = CarbonImmutable::parse($this->base, BusinessDate::TIMEZONE)->subDays($ago)->toDateString();
        $n = $this->clock[$date] = ($this->clock[$date] ?? -1) + 1;
        $at = CarbonImmutable::parse($date.' 07:30:00', BusinessDate::TIMEZONE)->addMinutes(2 * $n);
        Carbon::setTestNow($at);
        CarbonImmutable::setTestNow($at);

        return $date;
    }

    /** @param  list<string>  $args */
    private function execute(ShowcaseRun $c, string $op, array $args): void
    {
        $this->events++;
        $today = BusinessDate::today();
        match ($op) {
            'create' => $this->create($c),
            'pnw' => $this->pnw($c, $args),
            'order' => $this->order($c, $args, $today),
            'facts' => $this->facts($c),
            'pack' => $this->pack($c, $args),
            'buy' => $this->buy($c, $args, $today),
            'receive' => $this->receive($c, $args, $today),
            'deliver' => $this->deliver($c, $args, $today),
            'received' => $this->received($c, $today),
            'handover' => $this->handover($c, $today),
            'return' => $this->return($c, $args, $today),
            'cancel_delivery' => $this->cancelDelivery($c),
            'bast' => $this->joint($c, 'BAST', $args, $today),
            'bapb' => $this->joint($c, 'BAPB', $args, $today),
            'invoice' => $this->invoice($c, $args),
            'bill' => $this->bill($c, $args, $today),
            'kw' => $this->dependent($c, 'KW'),
            'spp' => $this->dependent($c, 'SPP'),
            'pay' => $this->pay($c, $args, $today),
            'voidpay' => $this->voidPayment($c),
            'writeoff' => $this->writeOff($c, $today),
            'revise' => $this->revise($c, $args[0] ?? 'PNW'),
            'void' => $this->voidDocument($c, $args[0] ?? 'PNW'),
            'complete' => $this->app->as($c->worker)->post("/projects/{$c->project->id}/complete"),
            'completenote' => $this->app->as($this->users['owner'])->post("/projects/{$c->project->id}/complete-with-note", ['reason' => $c->bp['note'] ?? 'Disetujui pemilik setelah pembahasan dengan klien.']),
            'reopen' => $this->app->as($this->users['owner'])->post("/projects/{$c->project->id}/reopen"),
            'cancel' => $this->app->as($c->worker)->post("/projects/{$c->project->id}/cancel", ['reason' => $c->bp['reason'] ?? 'Klien membatalkan pengadaan karena anggaran dialihkan.']),
        };
    }

    // ---- who does the work -----------------------------------------------------------------------------------------------------

    /** @return list<User> */
    private function workers(string $company): array
    {
        $keys = match ($company) {
            'C001' => ['admin1', 'owner'],
            'C002' => ['admin1', 'gudang', 'owner'],
            'C003' => ['gudang', 'keuangan', 'admin1', 'owner'],
            default => ['keuangan', 'owner'],
        };

        return array_map(fn (string $key) => $this->users[$key], $keys);
    }

    // ---- project ---------------------------------------------------------------------------------------------------------------

    private function create(ShowcaseRun $c): void
    {
        $bp = $c->bp;
        $company = $this->companies[$bp['co']];
        $client = $this->clients[$bp['client']];
        $data = $this->clientData[$bp['client']];
        $c->company = $company;

        $unitId = null;
        if (($bp['unit'] ?? null) !== false && $data['units'] !== []) {
            $unitName = $bp['unit'] ?? $data['units'][0][0];
            $unitId = $client->units()->where('name', $unitName)->value('id');
            $c->unitName = $unitName;
        }
        $contact = $this->contactWith($bp['client'], ['pic', 'ppk']) ?? ($data['contacts'][0] ?? null);
        $contactId = $contact === null ? null : $client->contacts()->where('name', $contact[0])->value('id');

        $uuid = (string) Str::uuid();
        $this->app->as($c->worker)->post('/projects', [
            'company_id' => $company->id, 'client_id' => $client->id, 'client_unit_id' => $unitId, 'client_contact_id' => $contactId,
            'title' => $bp['title'], 'channel' => $bp['channel'] ?? 'reguler', 'client_uuid' => $uuid,
        ]);
        $c->project = Project::query()->where('client_uuid', $uuid)->firstOrFail();

        $rows = [];
        foreach ($bp['items'] as $row) {
            [$key, $quantity] = $row;
            $product = $this->products[$key] ?? throw new RuntimeException("Showcase: unknown product {$key}.");
            $price = $row[2] ?? $product->default_price;
            $rows[] = ['product_id' => $product->id, 'kind' => $product->kind, 'name' => $product->name, 'specification' => $product->specification,
                'quantity' => (string) $quantity, 'unit' => $product->unit, 'unit_price' => (int) $price];
        }
        $this->app->as($c->worker)->put("/projects/{$c->project->id}/items", [
            'version' => $c->project->version, 'tax_mode' => $bp['tax'] ?? $c->project->tax_mode->value, 'items' => $rows,
        ]);
        $c->project->refresh();
        $c->items = $c->project->items()->orderBy('position')->get()->all();
    }

    /** @param  list<string>  $args */
    private function pnw(ShowcaseRun $c, array $args): void
    {
        $uuid = (string) Str::uuid();
        $this->app->as($c->worker)->post("/projects/{$c->project->id}/documents", ['type' => 'PNW', 'client_uuid' => $uuid]);
        if (($args[0] ?? null) === 'draft') {
            return;
        }
        $this->finalize(Document::query()->where('client_uuid', $uuid)->firstOrFail(), $c->worker);
    }

    /** @param  list<string>  $args */
    private function order(ShowcaseRun $c, array $args, string $today): void
    {
        $kinds = ['spk' => ['spk', 'SPK'], 'sp' => ['surat_pesanan', 'SP'], 'po' => ['po_klien', 'PO'], 'kontrak' => ['kontrak', 'KTR'], 'siplah' => ['pesanan_siplah', 'SIPLAH'], 'pnw' => ['penawaran_disetujui', '']];
        [$kind, $abbr] = $kinds[$args[0] ?? 'spk'];
        $payload = ['client_order_kind' => $kind, 'client_order_date' => $today];
        if ($kind === 'penawaran_disetujui') {
            $payload['quotation_id'] = Document::query()->where('project_id', $c->project->id)->where('type', 'PNW')->where('status', 'final')
                ->orderByDesc('revision')->value('id') ?? throw new RuntimeException('Showcase: order:pnw needs a final Penawaran.');
        } else {
            $year = substr($today, 0, 4);
            $payload['client_order_number'] = sprintf('%03d/%s/%s/%s/%s', 10 + ($c->index * 7) % 90, $abbr, strtoupper(substr($c->bp['client'], 0, 6)), self::roman((int) substr($today, 5, 2)), $year);
        }
        $this->app->as($c->worker)->post("/projects/{$c->project->id}/client-order", $payload);
        $c->project->refresh();
        if (! ($c->bp['nofacts'] ?? false)) {
            $this->facts($c);
        }
    }

    private function facts(ShowcaseRun $c): void
    {
        $c->project->refresh();
        $bp = $c->bp;
        $data = $this->clientData[$bp['client']];
        $kind = $data['kind'];
        $institutional = in_array($kind, ['instansi', 'sekolah', 'universitas'], true);
        $year = substr(BusinessDate::today(), 0, 4);
        $person = fn (?array $p) => $p === null ? null : ['name' => $p[0], 'nip' => $p[2] ?? null, 'position' => $p[1]];
        $facts = [
            'location' => $c->unitName ? $this->unitAddress($bp['client'], $c->unitName) : $data['address'],
            'delivery_period' => '14 hari kalender sejak pesanan diterima',
            'request_ref' => $institutional ? ['number' => sprintf('%03d/PNW-PERMINTAAN/%s', 20 + $c->index, $year), 'date' => CarbonImmutable::parse(BusinessDate::today())->subDays(12)->toDateString()] : null,
            'ppk' => $person($this->contactWith($bp['client'], ['ppk'])),
            'treasurer' => $person($this->contactWith($bp['client'], ['bendahara'])),
            'receiver' => $person($this->contactWith($bp['client'], ['penerima', 'pic', 'ppk']) ?? ($data['contacts'][0] ?? null)),
            'inspection_team' => array_values(array_filter(array_map(
                fn (array $p) => in_array('pemeriksa', $p[3] ?? [], true) ? $person($p) : null,
                $data['contacts'],
            ))) ?: [$person($this->contactWith($bp['client'], ['pic', 'penerima', 'ppk']) ?? ($data['contacts'][0] ?? ['Petugas Penerima', 'Staf']))],
        ];
        if ($institutional) {
            $facts += ['funding_source' => match ($kind) {
                'sekolah' => 'Dana BOS '.$year, 'universitas' => 'DIPA BLU '.$year, default => 'APBD '.$year,
            }, 'fiscal_year' => $year, 'account_code' => '5.1.02.01.01.0024'];
        }
        if (($bp['channel'] ?? 'reguler') === 'siplah') {
            $facts += ['siplah_code' => sprintf('SIP-%d-%05d', $year, 40000 + $c->index * 37), 'siplah_va' => sprintf('88%014d', 1000000 + $c->index * 9173)];
        }
        $this->app->as($c->worker)->put("/projects/{$c->project->id}/facts", ['version' => $c->project->version, 'facts' => $facts]);
        $c->project->refresh();
        $c->factsDone = true;
    }

    /** @param  list<string>  $args */
    private function pack(ShowcaseRun $c, array $args): void
    {
        $presets = ['umum' => [['PNW', 'SJ', 'BAST', 'INV', 'KW'], []], 'instansi' => [['PNW', 'SJ', 'BAST', 'BAPB', 'INV', 'KW', 'SPP'], ['pesanan_klien']]];
        [$types, $uploads] = $presets[$args[0] ?? 'umum'];
        $this->app->as($c->worker)->put("/projects/{$c->project->id}/document-pack", ['types' => $types, 'uploads' => $uploads, 'preset' => null, 'remember' => false]);
    }

    // ---- purchasing and stock ----------------------------------------------------------------------------------------------------

    /** @param  list<string>  $args */
    private function buy(ShowcaseRun $c, array $args, string $today): void
    {
        $mode = $args[0] ?? 'po';
        $groups = [];
        foreach ($c->items as $item) {
            $key = $this->keyOf($c, $item);
            $data = $this->productData[$key];
            if ($data['supplier'] === null || ($data['kind'] === 'service' && $data['supplier'] === null)) {
                continue;
            }
            $groups[$data['supplier']][] = [$item, $key, $data];
        }
        $tax = $c->company->taxOn($today)->isPkp ? 'exclusive' : 'none';
        foreach ($groups as $supplier => $lines) {
            $uuid = (string) Str::uuid();
            $payload = [
                'company_id' => $c->company->id, 'client_uuid' => $uuid, 'supplier_id' => $this->suppliers[$supplier]->id, 'project_id' => $c->project->id,
                'tax_mode' => $tax, 'order_date' => $today, 'requested_delivery_date' => CarbonImmutable::parse($today)->addDays(5)->toDateString(),
                'delivery_address' => $c->company->address, 'po_title' => $c->index % 4 === 3 ? 'Surat Pesanan' : 'Purchase Order',
                'notes' => null,
                'lines' => array_map(function (array $row) use ($c) {
                    [$item, $key, $data] = $row;
                    $tracked = $data['kind'] === 'goods';

                    return ['product_id' => $item->product_id, 'project_item_id' => $item->id, 'name' => $item->name, 'specification' => $item->specification,
                        'quantity' => self::q(BigDecimal::of((string) $item->quantity)), 'unit' => $item->unit,
                        'unit_price' => $this->cost($key, (int) $item->unit_price), 'into_stock' => $tracked && ! ($c->bp['direct'] ?? false)];
                }, $lines),
            ];
            $this->app->as($c->buyer)->post('/purchases', $payload);
            $purchase = Purchase::query()->where('client_uuid', $uuid)->firstOrFail();
            if ($mode === 'po') {
                $docUuid = (string) Str::uuid();
                $this->app->as($c->buyer)->post("/purchases/{$purchase->id}/po", ['client_uuid' => $docUuid]);
                $this->finalize(Document::query()->where('client_uuid', $docUuid)->firstOrFail(), $c->buyer);
            } elseif ($mode === 'ordered') {
                $this->app->as($c->buyer)->post("/purchases/{$purchase->id}/ordered");
            }
            $c->purchases[] = $purchase->id;
        }
    }

    /** @param  list<string>  $args */
    private function receive(ShowcaseRun $c, array $args, string $today): void
    {
        $fraction = (float) ($args[0] ?? 1);
        foreach ($c->purchases as $id) {
            $purchase = Purchase::query()->with('lines')->findOrFail($id);
            if (! in_array($purchase->status, ['ordered', 'partially_received'], true)) {
                continue;
            }
            $remaining = Receiving::remaining($purchase);
            $lines = [];
            foreach ($purchase->lines as $line) {
                $left = BigDecimal::of($remaining[$line->id] ?? '0');
                if ($left->isZero()) {
                    continue;
                }
                $take = $fraction >= 1 ? $left : $left->multipliedBy((string) $fraction)->toScale(0, RoundingMode::Down);
                if ($take->isZero() && $left->isGreaterThanOrEqualTo(1)) {
                    $take = BigDecimal::one();
                }
                if ($take->isZero()) {
                    continue;
                }
                $lines[] = ['purchase_line_id' => $line->id, 'quantity' => self::q($take), 'unit_cost' => Receiving::defaultCost($purchase, $line)];
            }
            if ($lines === []) {
                continue;
            }
            $this->app->as($c->buyer)->post('/stock/receipts', [
                'company_id' => $purchase->company_id, 'source' => 'purchase', 'purchase_id' => $purchase->id, 'purchase_version' => $purchase->version,
                'supplier_reference' => sprintf('SJ-%s-%04d', strtoupper(substr($purchase->supplier->name, 3, 3)), 1000 + $purchase->id * 3),
                'record_date' => $today, 'client_uuid' => (string) Str::uuid(), 'lines' => $lines,
            ]);
        }
    }

    // ---- deliveries ------------------------------------------------------------------------------------------------------------

    /** @param  list<string>  $args  [fraction, mode] where mode is `direct`, `stock` or `draft` */
    private function deliver(ShowcaseRun $c, array $args, string $today): void
    {
        $fraction = is_numeric($args[0] ?? null) ? (float) $args[0] : 1.0;
        $mode = array_values(array_filter($args, fn ($a) => ! is_numeric($a)))[0] ?? 'auto';
        $remaining = DeliveryProgress::remaining($c->items);
        $lines = [];
        foreach ($c->items as $item) {
            if ($item->kind !== 'goods') {
                continue;
            }
            $left = BigDecimal::of($remaining[$item->id] ?? '0');
            if ($left->isZero()) {
                continue;
            }
            $qty = $fraction >= 1 ? $left : $left->multipliedBy((string) $fraction)->toScale(0, RoundingMode::Up);
            if ($qty->isGreaterThan($left)) {
                $qty = $left;
            }
            if ($qty->isZero()) {
                continue;
            }
            $key = $this->keyOf($c, $item);
            $tracked = ($this->productData[$key]['kind'] ?? 'goods') === 'goods';
            $balance = $item->product_id === null ? '0' : (string) (DB::table('stock_balances')->where('company_id', $c->company->id)->where('product_id', $item->product_id)->value('quantity') ?? '0');
            $stock = $tracked && $mode !== 'direct' && ($mode === 'draft' || BigDecimal::of($balance)->isGreaterThanOrEqualTo($qty));
            $serial = in_array($key, self::SERIAL, true) && $qty->isLessThanOrEqualTo(12)
                ? implode(', ', array_map(fn ($n) => sprintf('SN%02d%s', $c->index, strtoupper(substr(md5($key.$c->index.$n), 0, 7))), range(1, (int) $qty->toScale(0, RoundingMode::Down)->toInt())))
                : null;
            $lines[] = ['project_item_id' => $item->id, 'quantity' => self::q($qty), 'source' => $stock ? 'stock' : 'direct', 'serial_numbers' => $serial];
        }
        if ($lines === []) {
            throw new RuntimeException("Showcase: project {$c->index} has nothing left to deliver.");
        }
        $uuid = (string) Str::uuid();
        $this->app->as($c->worker)->post("/projects/{$c->project->id}/deliveries", [
            'send_date' => $today, 'address' => $this->deliveryAddress($c), 'recipient_name' => $this->recipient($c),
            'notes' => $c->index % 3 === 0 ? 'Mohon diperiksa bersama saat barang tiba.' : null, 'client_uuid' => $uuid, 'lines' => $lines,
            'finalize' => $mode !== 'draft', 'finalize_uuid' => (string) Str::uuid(),
        ]);
        $c->deliveries[] = Delivery::query()->where('client_uuid', $uuid)->firstOrFail()->id;
    }

    private function received(ShowcaseRun $c, string $today): void
    {
        $delivery = $this->latestDelivery($c, 'sent') ?? throw new RuntimeException("Showcase: project {$c->index} has no sent delivery to confirm.");
        $this->app->as($c->worker)->post("/deliveries/{$delivery->id}/receipt", ['received_date' => $today, 'received_by' => $this->recipient($c)]);
    }

    private function handover(ShowcaseRun $c, string $today): void
    {
        $remaining = DeliveryProgress::remaining($c->items);
        $lines = [];
        foreach ($c->items as $item) {
            if ($item->kind === 'service' && BigDecimal::of($remaining[$item->id] ?? '0')->isPositive()) {
                $lines[] = ['project_item_id' => $item->id, 'quantity' => self::q(BigDecimal::of($remaining[$item->id]))];
            }
        }
        if ($lines === []) {
            throw new RuntimeException("Showcase: project {$c->index} has no service left to hand over.");
        }
        $uuid = (string) Str::uuid();
        $this->app->as($c->worker)->post("/projects/{$c->project->id}/handovers", [
            'date' => $today, 'recipient_name' => $this->recipient($c), 'notes' => 'Pekerjaan selesai dan diuji bersama petugas klien.',
            'client_uuid' => $uuid, 'lines' => $lines,
        ]);
        $c->deliveries[] = Delivery::query()->where('client_uuid', $uuid)->firstOrFail()->id;
    }

    /** @param  list<string>  $args */
    private function return(ShowcaseRun $c, array $args, string $today): void
    {
        $fraction = (float) ($args[0] ?? 0.3);
        $delivery = Delivery::query()->where('project_id', $c->project->id)->where('kind', 'goods')->where('status', 'received')
            ->orderBy('id')->firstOrFail();
        $line = $delivery->lines()->where('source', 'stock')->orderBy('id')->first() ?? $delivery->lines()->orderBy('id')->firstOrFail();
        $qty = BigDecimal::of((string) $line->quantity)->multipliedBy((string) $fraction)->toScale(0, RoundingMode::Up);
        $this->app->as($c->worker)->post("/deliveries/{$delivery->id}/returns", [
            'return_date' => $today, 'reason' => 'damaged', 'note' => 'Kemasan penyok dan unit tidak menyala saat diuji penerima.', 'client_uuid' => (string) Str::uuid(),
            'lines' => [['delivery_line_id' => $line->id, 'quantity' => self::q($qty)]],
        ]);
    }

    private function cancelDelivery(ShowcaseRun $c): void
    {
        $delivery = $this->latestDelivery($c, 'sent') ?? throw new RuntimeException("Showcase: project {$c->index} has no sent delivery to cancel.");
        $this->app->as($c->worker)->post("/deliveries/{$delivery->id}/cancel", ['reason' => 'Alamat tujuan berubah, pengiriman dijadwalkan ulang.']);
    }

    // ---- joint records, invoices and payments ------------------------------------------------------------------------------------

    /** @param  list<string>  $args */
    private function joint(ShowcaseRun $c, string $type, array $args, string $today): void
    {
        if (! $c->factsDone) {
            $this->facts($c);
        }
        $scope = Delivery::query()->where('project_id', $c->project->id)->where('status', 'received')
            ->when($type === 'BAPB', fn ($q) => $q->where('kind', 'goods'))->orderBy('id')->pluck('id')->all();
        if ($scope === []) {
            throw new RuntimeException("Showcase: project {$c->index} has no received delivery for {$type}.");
        }
        $uuid = (string) Str::uuid();
        $this->app->as($c->worker)->post("/projects/{$c->project->id}/documents", ['type' => $type, 'client_uuid' => $uuid]);
        $doc = Document::query()->where('client_uuid', $uuid)->firstOrFail();
        $payload = ['version' => $doc->version, 'document_date' => $today, 'signatory_id' => $doc->signatory_id, 'scope' => $scope];
        if ($type === 'BAPB') {
            $notes = ($args[0] ?? null) === 'notes';
            $payload += ['result' => $notes ? 'with_notes' : 'complete', 'result_note' => $notes ? 'Satu unit memiliki goresan ringan pada casing, tidak mempengaruhi fungsi.' : null];
        } else {
            $payload += ['show_values' => false];
        }
        $this->app->as($c->worker)->patch("/documents/{$doc->id}", $payload);
        $this->finalize($doc->refresh(), $c->worker);
    }

    /** @param  list<string>  $args  `full`, `termin:30`, `perdelivery`, with `nota` and `draft` flags */
    private function invoice(ShowcaseRun $c, array $args): void
    {
        $kind = 'full';
        $payload = ['layout' => in_array('nota', $args, true) ? 'nota' : 'invoice'];
        if (($args[0] ?? '') === 'termin') {
            $kind = 'termin';
            $payload['termin_percent'] = $args[1];
        } elseif (($args[0] ?? '') === 'perdelivery') {
            $kind = 'per_delivery';
            $invoiced = $c->invoicedDeliveries;
            $ids = Delivery::query()->where('project_id', $c->project->id)->where('kind', 'goods')->where('status', 'received')->orderBy('id')->pluck('id')
                ->reject(fn ($id) => in_array($id, $invoiced, true))->values()->all();
            if ($ids === []) {
                throw new RuntimeException("Showcase: project {$c->index} has no delivery left to invoice.");
            }
            $payload['delivery_ids'] = $ids;
            $c->invoicedDeliveries = [...$invoiced, ...$ids];
        }
        $uuid = (string) Str::uuid();
        $this->app->as($c->worker)->post("/projects/{$c->project->id}/invoices", $payload + ['kind' => $kind, 'client_uuid' => $uuid]);
        $invoice = Invoice::query()->where('client_uuid', $uuid)->firstOrFail();
        $c->invoices[] = $invoice->id;
        if (! in_array('draft', $args, true)) {
            $this->finalize($this->invoiceDocument($invoice), $c->worker);
        }
    }

    /** @param  list<string>  $args  [days until due] */
    private function bill(ShowcaseRun $c, array $args, string $today): void
    {
        $days = (int) ($args[0] ?? $c->company->due_days);
        foreach ($c->invoices as $id) {
            $invoice = Invoice::query()->findOrFail($id);
            if ($invoice->status !== 'final' || $invoice->billed_date !== null) {
                continue;
            }
            $this->app->as($c->worker)->post("/invoices/{$id}/billing", ['billed_date' => $today, 'due_date' => CarbonImmutable::parse($today)->addDays($days)->toDateString()]);
        }
    }

    private function dependent(ShowcaseRun $c, string $type): void
    {
        $invoice = Invoice::query()->where('project_id', $c->project->id)->where('status', 'final')->orderByDesc('id')->firstOrFail();
        $uuid = (string) Str::uuid();
        $this->app->as($c->worker)->post("/projects/{$c->project->id}/documents", ['type' => $type, 'source_id' => $invoice->id, 'client_uuid' => $uuid]);
        $this->finalize(Document::query()->where('client_uuid', $uuid)->firstOrFail(), $c->worker);
    }

    /** @param  list<string>  $args  [fraction, pattern (gov|siplah|bank), method (transfer|tunai)] */
    private function pay(ShowcaseRun $c, array $args, string $today): void
    {
        $fraction = is_numeric($args[0] ?? null) ? (float) $args[0] : 1.0;
        $pattern = array_values(array_intersect($args, ['gov', 'siplah', 'bank']))[0] ?? null;
        $method = in_array('tunai', $args, true) ? 'tunai' : 'transfer';
        $invoice = null;
        foreach (array_reverse($c->invoices) as $id) {
            $candidate = Invoice::query()->findOrFail($id);
            if ($candidate->status === 'final' && InvoiceBalances::remaining($candidate) > 0) {
                $invoice = $candidate;
            }
        }
        if ($invoice === null) {
            throw new RuntimeException("Showcase: project {$c->index} has no invoice with a balance to pay.");
        }
        $remaining = InvoiceBalances::remaining($invoice);
        $settle = $fraction >= 1 ? $remaining : min($remaining, max(1000, (int) (round($invoice->total * $fraction / 1000) * 1000)));
        $deductions = [];
        if ($fraction >= 1 && $pattern !== null) {
            $base = (int) ($invoice->dpp ?: $invoice->subtotal);
            $deductions = match ($pattern) {
                'gov' => array_values(array_filter([
                    (int) $invoice->ppn > 0 ? ['type' => 'ppn_dipungut', 'amount' => (int) $invoice->ppn, 'reference' => 'SSP '.$today] : null,
                    ['type' => 'pph_22', 'amount' => (int) round($base * 0.015), 'reference' => 'Bukti potong '.substr($today, 0, 4).'-'.sprintf('%04d', $invoice->id)],
                ])),
                'siplah' => [
                    ['type' => 'fee_marketplace', 'amount' => (int) round($invoice->total * 0.01), 'reference' => 'Fee SIPLAH'],
                    ['type' => 'pph_22', 'amount' => (int) round($base * 0.015), 'reference' => null],
                ],
                'bank' => [['type' => 'biaya_bank', 'amount' => 6_500, 'reference' => null]],
            };
            // Never settle more than what is owed.
            while ($deductions !== [] && array_sum(array_column($deductions, 'amount')) >= $settle) {
                array_pop($deductions);
            }
        }
        $cash = $settle - array_sum(array_column($deductions, 'amount'));
        $this->app->as($c->worker)->post("/invoices/{$invoice->id}/payments", [
            'client_uuid' => (string) Str::uuid(), 'received_date' => $today, 'cash_amount' => $cash, 'method' => $method,
            'bank_account_id' => $method === 'transfer' ? $invoice->bank_account_id : null,
            'reference' => $method === 'transfer' ? sprintf('TRF/%s/%04d', str_replace('-', '', $today), $invoice->id * 7) : null,
            'deductions' => $deductions,
        ]);
        $c->payments[] = Payment::query()->where('invoice_id', $invoice->id)->orderByDesc('id')->value('id');
    }

    private function voidPayment(ShowcaseRun $c): void
    {
        $id = array_pop($c->payments) ?? throw new RuntimeException("Showcase: project {$c->index} has no payment to void.");
        $this->app->as($c->worker)->post("/payments/{$id}/void", ['reason' => 'Salah mencatat jumlah, bukti transfer dikoreksi oleh keuangan.']);
    }

    private function writeOff(ShowcaseRun $c, string $today): void
    {
        foreach (array_reverse($c->invoices) as $id) {
            $invoice = Invoice::query()->findOrFail($id);
            $left = InvoiceBalances::remaining($invoice);
            if ($invoice->status === 'final' && $left > 0) {
                $this->app->as($this->users['owner'])->post("/invoices/{$id}/write-off", [
                    'client_uuid' => (string) Str::uuid(), 'expected' => $left, 'reason' => 'Sisa selisih kecil disetujui pemilik untuk dihapuskan.', 'received_date' => $today,
                ]);

                return;
            }
        }
        throw new RuntimeException("Showcase: project {$c->index} has nothing to write off.");
    }

    // ---- revisions and voids ---------------------------------------------------------------------------------------------------

    private function revise(ShowcaseRun $c, string $type): void
    {
        $final = $this->finalDocument($c, $type);
        $this->app->as($c->worker)->post("/documents/{$final->id}/revise", ['reason' => 'Penyesuaian isi dokumen sesuai permintaan klien.', 'client_uuid' => (string) Str::uuid()]);
        $draft = Document::query()->where('lineage_id', $final->lineage_id)->where('status', 'draft')->orderByDesc('id')->firstOrFail();
        if ($type === 'PNW') {
            $this->app->as($c->worker)->patch("/documents/{$draft->id}", [
                'version' => $draft->version, 'document_date' => BusinessDate::today(), 'signatory_id' => $draft->signatory_id,
                'validity_date' => CarbonImmutable::parse(BusinessDate::today())->addDays(14)->toDateString(),
                'notes' => 'Harga disesuaikan setelah negosiasi dengan klien.',
            ]);
            $draft->refresh();
        }
        $this->finalize($draft, $c->worker);
    }

    private function voidDocument(ShowcaseRun $c, string $type): void
    {
        $final = $this->finalDocument($c, $type);
        $this->app->as($c->worker)->post("/documents/{$final->id}/void", ['reason' => 'Dokumen salah diterbitkan dan diganti dengan yang baru.']);
        if (in_array($type, ['INV', 'NOTA'], true)) {
            $c->invoices = array_values(array_filter($c->invoices, fn ($id) => (int) $id !== (int) $final->source_id));
        }
    }

    // ---- helpers -----------------------------------------------------------------------------------------------------------------

    private function finalize(Document $document, User $user): void
    {
        $this->app->as($user)->json('POST', "/documents/{$document->id}/finalize", ['version' => $document->version, 'client_uuid' => (string) Str::uuid()]);
    }

    private function invoiceDocument(Invoice $invoice): Document
    {
        return Document::query()->where('source_type', 'invoice')->where('source_id', $invoice->id)->whereIn('type', ['INV', 'NOTA'])
            ->orderByDesc('revision')->orderByDesc('id')->firstOrFail();
    }

    private function finalDocument(ShowcaseRun $c, string $type): Document
    {
        return Document::query()->where('project_id', $c->project->id)->where('type', $type)->where('status', 'final')
            ->orderByDesc('id')->first() ?? throw new RuntimeException("Showcase: project {$c->index} has no final {$type}.");
    }

    private function latestDelivery(ShowcaseRun $c, string $status): ?Delivery
    {
        return Delivery::query()->where('project_id', $c->project->id)->where('status', $status)->orderByDesc('id')->first();
    }

    /** The catalogue key of a project item (items keep their product, free text has none). */
    private function keyOf(ShowcaseRun $c, ProjectItem $item): string
    {
        foreach ($this->products as $key => $product) {
            if ($product->id === $item->product_id) {
                return $key;
            }
        }
        throw new RuntimeException("Showcase: item {$item->name} has no catalogue product.");
    }

    /** A quantity as the forms send it: no trailing zeros ("5", "2.5"). */
    private static function q(BigDecimal|string $value): string
    {
        $text = (string) $value;

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    /** What the company pays its supplier: 74 to 88 per cent of the selling price, to the nearest Rp 500. */
    public static function cost(string $key, int $price): int
    {
        $factor = 0.74 + (crc32($key) % 15) / 100;

        return max(500, (int) (round($price * $factor / 500) * 500));
    }

    /**
     * @param  list<string>  $roles
     * @return array<int, mixed>|null
     */
    private function contactWith(string $client, array $roles): ?array
    {
        foreach ($roles as $role) {
            foreach ($this->clientData[$client]['contacts'] as $contact) {
                if (in_array($role, $contact[3] ?? [], true)) {
                    return $contact;
                }
            }
        }

        return null;
    }

    private function unitAddress(string $client, string $unitName): ?string
    {
        foreach ($this->clientData[$client]['units'] as [$name, $address]) {
            if ($name === $unitName) {
                return $address;
            }
        }

        return null;
    }

    private function deliveryAddress(ShowcaseRun $c): string
    {
        $data = $this->clientData[$c->bp['client']];

        return ($c->unitName ? $this->unitAddress($c->bp['client'], $c->unitName) : null) ?? $data['address'].', '.$data['city'];
    }

    private function recipient(ShowcaseRun $c): string
    {
        $contact = $this->contactWith($c->bp['client'], ['penerima', 'pic', 'ppk']);

        return $contact[0] ?? 'Petugas Penerima';
    }

    private static function roman(int $month): string
    {
        return ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][$month - 1];
    }
}
