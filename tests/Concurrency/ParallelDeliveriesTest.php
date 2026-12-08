<?php

use App\Domain\Deliveries\DeliveryCancellation;
use App\Domain\Deliveries\DeliveryProgress;
use App\Domain\Deliveries\DeliveryReceipts;
use App\Domain\Deliveries\DeliveryReturns;
use App\Domain\Deliveries\DeliveryWriter;
use App\Domain\Documents\FinalizeDocument;
use App\Exceptions\InsufficientStock;
use App\Models\Delivery;
use App\Models\DeliveryReturn;
use App\Models\Document;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\DeliveryActions;
use Tests\Support\DeliveryScenario;
use Tests\Support\ParallelRunner;

/*
 * Parallel requests against the project row lock (docs/02 §9, BR-51, BR-103): the last unit goes to exactly one
 * delivery, a repeated key makes one delivery, the last piece of stock goes to exactly one Surat Jalan, a replacement
 * and the cancelling of its return cannot both succeed, and a receipt and a cancellation cannot both win. The data is
 * committed (separate processes must see it), so the schema is rebuilt before and after each test.
 */

beforeEach(function () {
    Artisan::call('migrate:fresh', ['--force' => true]);
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
});

afterEach(function () {
    Artisan::call('migrate:fresh', ['--force' => true]);
});

/** A single-laptop line of a delivery payload for the item. */
function parLine(int $itemId, string $quantity = '1', string $source = 'direct'): array
{
    return [['project_item_id' => $itemId, 'quantity' => $quantity, 'source' => $source]];
}

function parCreate(DeliveryScenario $s, int $itemId, string $quantity = '1', string $source = 'direct', ?string $uuid = null): Closure
{
    return fn () => DeliveryWriter::create($s->project, [
        'send_date' => '2026-06-10', 'address' => 'Alamat Contoh', 'recipient_name' => 'Bpk. Contoh', 'notes' => null,
        'client_uuid' => $uuid ?? (string) Str::uuid(), 'lines' => parLine($itemId, $quantity, $source),
    ], $s->owner)[0]->id;
}

test('two parallel deliveries for the last unit: exactly one succeeds and the other is told the remainder', function () {
    $items = [];
    foreach (range(1, 4) as $n) {
        $items[] = DeliveryScenario::item($this->s->project, 10 + $n, "Barang rebutan {$n}", '1', 'goods', null);
    }
    foreach ($items as $item) {
        $outcome = ParallelRunner::run([
            'a' => parCreate($this->s, $item->id),
            'b' => parCreate($this->s, $item->id),
        ]);
        $ok = array_values(array_filter($outcome, fn ($o) => $o['ok']));
        $refused = array_values(array_filter($outcome, fn ($o) => ! $o['ok']));
        expect($ok)->toHaveCount(1)->and($refused)->toHaveCount(1)
            ->and($refused[0]['errors']['lines.0.quantity'][0])->toBe('Melebihi sisa yang belum dikirim (sisa 0 pcs).');
        expect(DB::table('delivery_lines')->where('project_item_id', $item->id)->count())->toBe(1);
    }
    expect(Delivery::query()->count())->toBe(4)->and(Document::query()->where('type', 'SJ')->count())->toBe(4);
})->group('T-DLV-01');

test('parallel requests with the same client_uuid make one delivery and both get it', function () {
    $item = DeliveryScenario::item($this->s->project, 11, 'Barang kembar', '3', 'goods', null);
    $uuid = (string) Str::uuid();
    $outcome = ParallelRunner::run([
        'a' => parCreate($this->s, $item->id, '1', 'direct', $uuid),
        'b' => parCreate($this->s, $item->id, '1', 'direct', $uuid),
        'c' => parCreate($this->s, $item->id, '1', 'direct', $uuid),
    ]);
    expect(array_column($outcome, 'ok'))->toBe([true, true, true])
        ->and(array_unique(array_column($outcome, 'result')))->toHaveCount(1)
        ->and(Delivery::query()->where('client_uuid', $uuid)->count())->toBe(1)
        ->and(DB::table('delivery_lines')->where('project_item_id', $item->id)->count())->toBe(1);
})->group('T-DLV-01');

test('parallel Surat Jalan for the last piece of stock: one is issued, the other is refused with INSUFFICIENT_STOCK and writes nothing', function () {
    $this->actingAs($this->s->owner);
    $other = Project::factory()->for($this->s->company)->for($this->s->project->client)->active()->create();
    $otherItem = DeliveryScenario::item($other, 1, 'Laptop 14 inci', '1', 'goods', $this->s->laptop->id);
    $this->s->laptopItem->forceFill(['quantity' => '1'])->save();
    DeliveryActions::stock('1', 5_000_000);

    $first = DeliveryActions::draft(lines: parLine($this->s->laptopItem->id, '1', 'stock'));
    $this->post("/projects/{$other->id}/deliveries", $this->s->payload(parLine($otherItem->id, '1', 'stock')))->assertSessionHasNoErrors();
    $second = Delivery::query()->where('project_id', $other->id)->sole();
    $finalize = fn (Delivery $delivery) => function () use ($delivery) {
        $document = $delivery->document();

        return app(FinalizeDocument::class)->run($document, $document->version, (string) Str::uuid(), $this->s->owner)->id;
    };

    $outcome = ParallelRunner::run(['a' => $finalize($first), 'b' => $finalize($second)]);
    $ok = array_values(array_filter($outcome, fn ($o) => $o['ok']));
    $refused = array_values(array_filter($outcome, fn ($o) => ! $o['ok']));
    expect($ok)->toHaveCount(1)->and($refused)->toHaveCount(1)->and($refused[0]['class'])->toBe(InsufficientStock::class);
    $balance = DB::table('stock_balances')->where('product_id', $this->s->laptop->id)->first();
    expect($balance->quantity)->toBe('0.000')->and($balance->value)->toBe(0)
        ->and(DB::table('stock_movements')->where('kind', 'delivery')->count())->toBe(1)
        ->and(Delivery::query()->where('status', 'sent')->count())->toBe(1)->and(Delivery::query()->where('status', 'draft')->count())->toBe(1)
        ->and(Document::query()->where('type', 'SJ')->where('status', 'final')->count())->toBe(1)
        ->and(DB::table('document_issues')->where('event', 'issued')->count())->toBe(1);
})->group('T-STK-03');

test('a replacement and the cancelling of its return cannot both succeed: delivered never exceeds ordered', function () {
    $this->actingAs($this->s->owner);
    DeliveryActions::stock();
    $delivery = DeliveryActions::sent(lines: parLine($this->s->laptopItem->id, '2', 'stock'));
    DeliveryActions::receive($delivery)->assertSessionHasNoErrors();
    $line = $delivery->lines()->sole();
    $this->post("/deliveries/{$delivery->id}/returns", ['return_date' => '2026-06-10', 'reason' => 'damaged', 'client_uuid' => (string) Str::uuid(),
        'lines' => [['delivery_line_id' => $line->id, 'quantity' => '1']]])->assertSessionHasNoErrors();
    $return = DeliveryReturn::query()->sole();

    $outcome = ParallelRunner::run([
        'replacement' => parCreate($this->s, $this->s->laptopItem->id, '1', 'stock'),
        'cancel' => fn () => DeliveryReturns::cancel($return, 'Retur salah dicatat', $this->s->owner)->id,
    ]);
    expect(array_column($outcome, 'ok'))->toContain(true)->not->toBe([true, true]);
    $net = DeliveryProgress::delivered([$this->s->laptopItem->id])[$this->s->laptopItem->id];
    expect((float) $net)->toBeLessThanOrEqual(2.0);
})->group('T-DLV-04');

test('a receipt and a cancellation of the same delivery cannot both win', function () {
    $this->actingAs($this->s->owner);
    DeliveryActions::stock();
    $delivery = DeliveryActions::sent(lines: parLine($this->s->laptopItem->id, '2', 'stock'));

    $outcome = ParallelRunner::run([
        'receipt' => fn () => DeliveryReceipts::confirm($delivery, ['received_date' => '2026-06-10', 'received_by' => 'Bu Penerima'], null, $this->s->owner)->status,
        'cancel' => fn () => DeliveryCancellation::run($delivery, 'Pengiriman dibatalkan klien', $this->s->owner)->status,
    ]);
    expect(array_column($outcome, 'ok'))->toContain(true)->not->toBe([true, true]);
    $delivery->refresh();
    $balance = DB::table('stock_balances')->where('product_id', $this->s->laptop->id)->first();
    if ($delivery->status === 'received') {
        expect(Document::query()->where('type', 'SJ')->value('status'))->toBe('final')->and($balance->quantity)->toBe('3.000');
    } else {
        expect($delivery->status)->toBe('cancelled')->and(Document::query()->where('type', 'SJ')->value('status'))->toBe('void')
            ->and($balance->quantity)->toBe('5.000')->and($balance->value)->toBe(25_000_000);
    }
})->group('T-DLV-03');
