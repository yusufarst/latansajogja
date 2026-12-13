<?php

use App\Domain\Money\TaxCalculator;
use App\Enums\TaxMode;
use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\CompanySignatory;
use App\Models\CompanyTaxSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BackupWorld;

/* T-CO-02 A document uses the tax version effective on its date (A-CO-06, BR-20, BR-23). */

function taxCompany(): Company
{
    test()->actingAs(User::factory()->owner()->create())->withSession(['auth.password_confirmed_at' => time()]);
    test()->post('/settings/companies', ['legal_name' => 'PT Contoh Pajak', 'code' => 'C001'])->assertSessionHasNoErrors();

    return Company::query()->where('code', 'C001')->sole();
}

function taxVersion(string $from, array $overrides = []): array
{
    return ['effective_from' => $from, 'is_pkp' => true, 'ppn_rate' => '12', 'dpp_numerator' => 11, 'dpp_denominator' => 12, 'rounding' => 'half_up', ...$overrides];
}

test('the tax version effective on the document date applies', function () {
    $company = taxCompany();

    $this->post("/settings/companies/{$company->id}/tax-settings", taxVersion('2026-07-01'))->assertSessionHasNoErrors();
    $this->post("/settings/companies/{$company->id}/tax-settings", taxVersion('2027-01-01', ['ppn_rate' => '11,5', 'rounding' => 'down']))->assertSessionHasNoErrors();

    expect($company->taxOn('2026-06-30')->isPkp)->toBeFalse()
        ->and($company->taxOn('2026-07-01')->rate)->toBe('12.00')
        ->and($company->taxOn('2026-12-31')->rate)->toBe('12.00')
        ->and($company->taxOn('2027-01-01')->toArray())->toBe(['is_pkp' => true, 'ppn_rate' => '11.50', 'dpp_numerator' => 11, 'dpp_denominator' => 12, 'rounding' => 'down']);

    $r = TaxCalculator::compute(28_200_000, TaxMode::Exclusive, $company->taxOn('2026-12-04'));
    expect([$r->dpp, $r->ppn, $r->total])->toBe([25_850_000, 3_102_000, 31_302_000])
        ->and(ActivityLog::query()->where('action', 'A-CO-06')->count())->toBe(2);
})->group('T-CO-02');

test('a second version on the same date and invalid values are refused', function () {
    $company = taxCompany();
    $this->post("/settings/companies/{$company->id}/tax-settings", taxVersion('2026-07-01'))->assertSessionHasNoErrors();

    $this->post("/settings/companies/{$company->id}/tax-settings", taxVersion('2026-07-01'))
        ->assertSessionHasErrors(['effective_from' => __('companies.tax_date_taken')]);
    $this->post("/settings/companies/{$company->id}/tax-settings", taxVersion('2026-08-01', ['ppn_rate' => '120']))->assertSessionHasErrors('ppn_rate');
    $this->post("/settings/companies/{$company->id}/tax-settings", taxVersion('2026-08-01', ['dpp_denominator' => 0]))->assertSessionHasErrors('dpp_denominator');
    $this->post("/settings/companies/{$company->id}/tax-settings", taxVersion('2026-08-01', ['rounding' => 'up']))->assertSessionHasErrors('rounding');
    $this->post("/settings/companies/{$company->id}/tax-settings", taxVersion('01-08-2026'))->assertSessionHasErrors('effective_from');
})->group('T-CO-02');

test('tax versions are append-only in the database', function () {
    $company = taxCompany();
    $setting = CompanyTaxSetting::query()->where('company_id', $company->id)->sole();

    expect(fn () => DB::transaction(fn () => DB::table('company_tax_settings')->where('id', $setting->id)->update(['ppn_rate' => '11.00'])))
        ->toThrow(QueryException::class, 'append-only');
    expect(fn () => DB::transaction(fn () => DB::table('company_tax_settings')->where('id', $setting->id)->delete()))
        ->toThrow(QueryException::class, 'append-only');
})->group('T-CO-02');

test('a tax version must start after the date of the last issued document', function () {
    Storage::fake('local'); // finalizing writes the numbering guard and the PDF
    $this->travelTo(CarbonImmutable::parse('2026-09-10 03:00:00', 'UTC'));
    $company = taxCompany();
    $company->forceFill(['legal_form' => 'PT', 'address' => 'Jl. Contoh No. 1', 'city' => 'Yogyakarta', 'phone' => '0274 000000', 'email' => 'kantor@example.test'])->save();
    $signatory = new CompanySignatory(['name' => 'Penanda Contoh', 'position' => 'Direktur', 'is_default' => true]);
    $signatory->company_id = $company->id;
    $signatory->save();
    auth()->user()->forgetScope(); // the company was created after the owner's scope was read
    // A draft alone does not lock a date: only an issued document does.
    BackupWorld::draftDocument($this, $company, 'Draf saja');
    $this->post("/settings/companies/{$company->id}/tax-settings", taxVersion('2026-09-01'))->assertSessionHasNoErrors();

    $final = BackupWorld::finalDocument($this, $company);
    expect($final->status)->toBe('final')->and($final->document_date->toDateString())->toBe('2026-09-10');

    $locked = __('companies.tax_date_locked', ['date' => '10 September 2026']);
    $this->post("/settings/companies/{$company->id}/tax-settings", taxVersion('2026-09-10'))->assertSessionHasErrors(['effective_from' => $locked]);
    $this->post("/settings/companies/{$company->id}/tax-settings", taxVersion('2026-09-05', ['ppn_rate' => '11']))->assertSessionHasErrors(['effective_from' => $locked]);
    expect(CompanyTaxSetting::query()->where('company_id', $company->id)->count())->toBe(2)
        ->and($company->taxOn('2026-09-10')->rate)->toBe('12.00');

    // A later version is accepted; the issued document keeps the tax it was issued with.
    $this->post("/settings/companies/{$company->id}/tax-settings", taxVersion('2026-09-11', ['ppn_rate' => '11']))->assertSessionHasNoErrors();
    expect($company->taxOn('2026-09-10')->rate)->toBe('12.00')
        ->and($company->taxOn('2026-09-11')->rate)->toBe('11.00');

    // Another company's documents never lock this company's dates.
    $other = Company::factory()->create(['code' => 'C002']);
    $this->post("/settings/companies/{$other->id}/tax-settings", taxVersion('2026-09-10'))->assertSessionHasNoErrors();
})->group('T-CO-02');
