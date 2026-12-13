<?php

use App\Domain\Reports\ProjectProfitReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BillingActions;
use Tests\Support\DeliveryScenario;
use Tests\Support\ReportData;

/*
 * T-RPT-01 project profit counts what was invoiced without PPN (JOGJA-GAP-015, decision J-06): the price, never the DPP
 * nilai lain, which is only the tax base (BR-83).
 */

test('T-RPT-01 project profit counts the invoiced price without PPN, not the DPP nilai lain', function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-05-01 03:00:00', 'UTC'));
    $this->s = DeliveryScenario::make();
    BillingActions::prepare($this->s);
    BillingActions::tax($this->s, 'exclusive', '2026-01-01', '12.00', 11, 12);
    $this->s->project->forceFill(['tax_mode' => 'exclusive'])->save();
    $this->actingAs($this->s->owner);

    $this->travelTo(CarbonImmutable::parse('2026-05-05 03:00:00', 'UTC'));
    $invoice = BillingActions::final();
    // Rp 20.000.000 without PPN: DPP nilai lain 11/12 = Rp 18.333.333, PPN 12% of it = Rp 2.200.000.
    expect([(int) $invoice->subtotal, (int) $invoice->dpp, (int) $invoice->ppn, (int) $invoice->total])->toBe([20_000_000, 18_333_333, 2_200_000, 22_200_000]);

    $report = ReportData::report('/reports/project-profit');
    $row = ReportData::section($report, 'projects')['rows'][0];
    expect($row['revenue'])->toBe(20_000_000)->and($row['profit'])->toBe(20_000_000 - $row['cost'] - $row['write_off'])
        ->and(collect(ReportData::section($report, 'projects')['columns'])->firstWhere('key', 'revenue')['label'])->toBe(ProjectProfitReport::REVENUE_LABEL);
})->group('T-RPT-01');
