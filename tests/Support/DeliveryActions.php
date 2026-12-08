<?php

namespace Tests\Support;

use App\Models\Delivery;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Requests of the delivery tests (S9), run through the HTTP layer of the current Pest test, which holds the
 * {@see DeliveryScenario} as `$this->s`.
 */
final class DeliveryActions
{
    /** Opening stock for the laptop: 5 pcs worth Rp 5.000.000 each unless given. */
    public static function stock(string $quantity = '5', int $cost = 5_000_000, string $date = '2026-06-09'): void
    {
        test()->post('/stock/receipts', [
            'company_id' => test()->s->company->id, 'source' => 'opening', 'record_date' => $date, 'client_uuid' => (string) Str::uuid(),
            'lines' => [['product_id' => test()->s->laptop->id, 'quantity' => $quantity, 'unit_cost' => $cost]],
        ])->assertSessionHasNoErrors();
    }

    public static function create(array $payload): TestResponse
    {
        return test()->post('/projects/'.test()->s->project->id.'/deliveries', $payload);
    }

    /** @param  list<array<string, mixed>>  $lines */
    public static function draft(array $overrides = [], array $lines = []): Delivery
    {
        self::create(test()->s->payload($lines, $overrides))->assertSessionHasNoErrors();

        return Delivery::query()->latest('id')->firstOrFail();
    }

    /** A delivery taken through Simpan & finalkan: a final Surat Jalan and a sent delivery. */
    public static function sent(array $overrides = [], array $lines = []): Delivery
    {
        self::create(test()->s->payload($lines, [...$overrides, 'finalize' => true, 'finalize_uuid' => (string) Str::uuid()]))->assertSessionHasNoErrors();

        return Delivery::query()->latest('id')->firstOrFail();
    }

    public static function receive(Delivery $delivery, array $overrides = []): TestResponse
    {
        return test()->post("/deliveries/{$delivery->id}/receipt", ['received_date' => '2026-06-10', 'received_by' => 'Bu Penerima', ...$overrides]);
    }
}
