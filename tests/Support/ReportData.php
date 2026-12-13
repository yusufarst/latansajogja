<?php

namespace Tests\Support;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The synthetic books behind the report tests (T-RPT-01, T-RPT-02). Today is 2026-06-10 (WIB).
 *
 * The first project (Rp 22.400.000 with PPN, exclusive; DPP Rp 5.000.000 and PPN Rp 600.000 per 25% termin) was ordered on
 * 1 May; a second one (client *Klien Kedua*, no invoice) on 5 June.
 *
 * - A: issued and billed 5 May, due 20 May, Rp 1.000.000 received on 10 May.
 * - B: issued and billed 8 June, due 8 July, Rp 2.000.000 received on 8 June, then Rp 500.000 on 9 June with PPh 23
 *   Rp 112.000 and bank charges Rp 5.000 withheld.
 * - C: issued on 8 June, not yet billed.
 * - Other cost of Rp 150.000 on the first project.
 *
 * Open (billed, unsettled) today: A Rp 4.600.000 (21 days late), B Rp 2.983.000 (not due): Piutang Rp 7.583.000.
 */
final class ReportData
{
    public DeliveryScenario $s;

    public Invoice $a;

    public Invoice $b;

    public Invoice $c;

    public Project $second;

    /** Builds the books; call from `beforeEach` of a Pest test. */
    public static function build(): self
    {
        $t = test();
        Storage::fake('local');
        $t->travelTo(CarbonImmutable::parse('2026-05-01 03:00:00', 'UTC'));
        $d = new self;
        $d->s = DeliveryScenario::make();
        $t->s = $d->s;
        BillingActions::prepare($d->s, 'exclusive');
        $t->actingAs($d->s->owner);

        $t->travelTo(CarbonImmutable::parse('2026-05-05 03:00:00', 'UTC'));
        $d->a = BillingActions::final(['kind' => 'termin', 'termin_percent' => '25']);
        BillingActions::mark($d->a, ['billed_date' => '2026-05-05', 'due_date' => '2026-05-20'])->assertSessionHasNoErrors();
        $t->travelTo(CarbonImmutable::parse('2026-05-10 03:00:00', 'UTC'));
        BillingActions::pay($d->a, ['cash_amount' => 1_000_000, 'received_date' => '2026-05-10'])->assertSessionHasNoErrors();

        $t->travelTo(CarbonImmutable::parse('2026-06-05 03:00:00', 'UTC'));
        $d->second = Project::factory()->for($d->s->company)->for(Client::factory()->create(['name' => 'Klien Kedua']))->active()
            ->withItems([['Jasa konsultasi', '1', 3_000_000, 'service']])->create(['title' => 'Proyek kedua']);
        $t->post("/projects/{$d->s->project->id}/costs", [
            'client_uuid' => (string) Str::uuid(), 'cost_date' => '2026-06-05', 'category' => 'pengiriman',
            'description' => 'Ongkos kirim ke lokasi', 'amount' => 150_000,
        ])->assertSessionHasNoErrors();

        $t->travelTo(CarbonImmutable::parse('2026-06-08 03:00:00', 'UTC'));
        $d->b = BillingActions::final(['kind' => 'termin', 'termin_percent' => '25']);
        BillingActions::mark($d->b, ['billed_date' => '2026-06-08', 'due_date' => '2026-07-08'])->assertSessionHasNoErrors();
        BillingActions::pay($d->b, ['cash_amount' => 2_000_000, 'received_date' => '2026-06-08'])->assertSessionHasNoErrors();
        $d->c = BillingActions::final(['kind' => 'termin', 'termin_percent' => '25']);

        $t->travelTo(CarbonImmutable::parse('2026-06-09 03:00:00', 'UTC'));
        BillingActions::pay($d->b, [
            'cash_amount' => 500_000, 'received_date' => '2026-06-09',
            'deductions' => [['type' => 'pph_23', 'amount' => 112_000], ['type' => 'biaya_bank', 'amount' => 5_000]],
        ])->assertSessionHasNoErrors();

        $t->travelTo(CarbonImmutable::parse('2026-06-10 03:00:00', 'UTC'));

        return $d;
    }

    /** The report of a page as the screen gets it. @return array<string, mixed> */
    public static function report(string $url): array
    {
        return test()->get($url)->assertOk()->viewData('page')['props']['report'];
    }

    /** One section of a report by its key. @param array<string, mixed> $report @return array<string, mixed> */
    public static function section(array $report, string $key): array
    {
        foreach ($report['sections'] as $section) {
            if ($section['key'] === $key) {
                return $section;
            }
        }

        throw new \OutOfBoundsException("No section {$key} in the report {$report['key']}.");
    }
}
