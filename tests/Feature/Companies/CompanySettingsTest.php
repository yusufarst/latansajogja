<?php

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\CompanyBankAccount;
use App\Models\CompanySignatory;
use App\Models\Product;
use App\Models\Project;
use App\Models\StockRecord;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\StockChecks;

/* T-CO-01 Company settings (A-CO-01, A-CO-02, A-CO-04, A-CO-05, A-CO-08, A-CO-09, A-CO-12; BR-01, BR-05, BR-34). */

function companyOwner(bool $confirmed = true): User
{
    $owner = User::factory()->owner()->create();
    test()->actingAs($owner);
    if ($confirmed) {
        test()->withSession(['auth.password_confirmed_at' => time()]);
    }

    return $owner;
}

function newCompany(array $overrides = []): Company
{
    test()->post('/settings/companies', ['legal_name' => 'CV Contoh Sentosa', 'code' => 'C001', 'legal_form' => 'CV', ...$overrides])
        ->assertSessionHasNoErrors();

    return Company::query()->where('code', strtoupper(trim($overrides['code'] ?? 'C001')))->sole();
}

function identity(Company $company, array $overrides = []): array
{
    return [
        'legal_name' => $company->legal_name, 'code' => $company->code, 'legal_form' => $company->legal_form,
        'address' => 'Jl. Contoh No. 1', 'city' => 'Yogyakarta', 'phone' => '0274 000000', 'email' => 'kantor@example.test',
        'npwp' => '01.234.567.8-901.000', 'nib' => '0000000000000', 'version' => $company->version, ...$overrides,
    ];
}

test('a new company is offered the next free code and receives defaults', function () {
    companyOwner();
    Company::factory()->create(['code' => 'C002']);

    $this->get('/settings/companies')->assertInertia(fn ($page) => $page
        ->component('settings/companies/index')->where('nextCode', 'C001'));

    $company = newCompany(['code' => ' c001 ']);

    expect($company->is_active)->toBeTrue()
        ->and($company->due_days)->toBe(30)
        ->and($company->quotation_validity_days)->toBe(14)
        ->and($company->po_title)->toBe('Purchase Order')
        ->and($company->stock_negative_allowed)->toBeFalse()
        ->and($company->taxSettings()->count())->toBe(1)
        ->and($company->taxOn('2026-12-05')->isPkp)->toBeFalse()
        ->and(Company::nextFreeCode())->toBe('C003')
        ->and(ActivityLog::query()->where('action', 'A-CO-01')->where('subject_id', $company->id)->exists())->toBeTrue();
    $this->get("/settings/companies/{$company->id}")->assertOk()
        ->assertInertia(fn ($page) => $page->component('settings/companies/show')->where('company.number_example', 'LJ/C001/INV/'.now('Asia/Jakarta')->year.'/000001'));
})->group('T-CO-01');

test('company mutations need a recent password confirmation and the owner', function () {
    companyOwner(confirmed: false);
    $this->post('/settings/companies', ['legal_name' => 'CV Contoh', 'code' => 'C001'])->assertRedirect('/user/confirm-password');
    expect(Company::query()->count())->toBe(0);

    $company = Company::factory()->create();
    $admin = User::factory()->admin([$company->id])->create();
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->get('/settings/companies')->assertForbidden();
    $this->patch("/settings/companies/{$company->id}", identity($company, ['legal_name' => 'Diubah']))->assertForbidden();
})->group('T-CO-01');

test('the company code is unique and has 2–6 capital letters or digits starting with a letter', function (string $code) {
    companyOwner();
    Company::factory()->create(['code' => 'C001']);

    $this->post('/settings/companies', ['legal_name' => 'CV Contoh', 'code' => $code])->assertSessionHasErrors('code');
})->with(['C001', 'c001', 'A', '1ABC', 'ABCDEFG', 'AB-1', 'C0_1'])->group('T-CO-01');

test('the code can be corrected until the first project and is refused afterwards, also by the database', function () {
    companyOwner();
    $company = newCompany();

    $this->patch("/settings/companies/{$company->id}", identity($company, ['code' => 'CJ']))->assertSessionHasNoErrors();
    expect($company->fresh()->code)->toBe('CJ');

    // The first project locks the code (BR-34).
    Project::factory()->for($company)->create();
    $company->refresh();

    $this->patch("/settings/companies/{$company->id}", identity($company, ['code' => 'CX']))
        ->assertSessionHasErrors(['code' => __('companies.code_locked')]);
    $this->patch("/settings/companies/{$company->id}", identity($company, ['legal_name' => 'CV Contoh Baru']))->assertSessionHasNoErrors();
    expect($company->fresh()->legal_name)->toBe('CV Contoh Baru');

    expect(fn () => DB::table('companies')->where('id', $company->id)->update(['code' => 'CZ']))
        ->toThrow(QueryException::class, 'permanent');
})->group('T-CO-01');

test('JOGJA-DEF-005 the first stock record locks the code, and a code once held is never offered or accepted for another company', function () {
    companyOwner();
    $company = newCompany();
    $this->patch("/settings/companies/{$company->id}", identity($company, ['code' => 'CJ']))->assertSessionHasNoErrors();

    // C001 is no longer any company's code, but it was this one's: never suggested, refused with 422 for anyone else.
    expect(Company::nextFreeCode())->toBe('C002');
    $this->post('/settings/companies', ['legal_name' => 'CV Contoh Lain', 'code' => 'C001', 'legal_form' => 'CV'])
        ->assertSessionHasErrors(['code' => __('companies.code_taken')]);
    $other = newCompany(['code' => 'C002', 'legal_name' => 'CV Contoh Lain']);
    $this->patch("/settings/companies/{$other->id}", identity($other, ['code' => 'C001']))
        ->assertSessionHasErrors(['code' => __('companies.code_taken')]);
    expect(fn () => DB::transaction(fn () => DB::table('companies')->where('id', $other->id)->update(['code' => 'C001'])))
        ->toThrow(QueryException::class, 'used by another company');
    expect(fn () => DB::transaction(fn () => DB::table('company_codes_used')->where('code', 'C001')->delete()))
        ->toThrow(QueryException::class, 'append-only');
    expect($other->fresh()->code)->toBe('C002');

    // The company itself may take its earlier code back while nothing is numbered yet.
    $this->patch("/settings/companies/{$company->id}", identity($company->fresh(), ['code' => 'C001']))->assertSessionHasNoErrors();
    expect($company->fresh()->code)->toBe('C001')->and($company->fresh()->codeLocked())->toBeFalse();

    // A posted stock record (a TB here) carries the code in its number, so it locks the code like a project.
    $paper = Product::factory()->create(['name' => 'Kertas A4 80 g', 'unit' => 'rim', 'kind' => 'goods', 'track_stock' => true]);
    StockChecks::stock($company, $paper, '5', 50_000);
    expect(StockRecord::query()->where('company_id', $company->id)->value('number'))->toStartWith('TB-C001-')
        ->and($company->fresh()->codeLocked())->toBeTrue();
    $this->get("/settings/companies/{$company->id}")->assertInertia(fn ($page) => $page->where('company.code_locked', true));
    $this->patch("/settings/companies/{$company->id}", identity($company->fresh(), ['code' => 'CX']))
        ->assertSessionHasErrors(['code' => __('companies.code_locked')]);
    expect(fn () => DB::transaction(fn () => DB::table('companies')->where('id', $company->id)->update(['code' => 'CZ'])))
        ->toThrow(QueryException::class, 'permanent');
    expect($company->fresh()->code)->toBe('C001');
})->group('T-CO-01');

test('identity edits normalise the NPWP, check its length and refuse a stale version', function () {
    $owner = companyOwner();
    $company = newCompany();

    $this->patch("/settings/companies/{$company->id}", identity($company))->assertSessionHasNoErrors();
    $company->refresh();
    expect($company->npwp)->toBe('012345678901000')->and($company->version)->toBe(2)
        ->and(ActivityLog::query()->where('action', 'A-CO-02')->latest('id')->first()->changes)->toHaveKey('npwp');

    $this->patch("/settings/companies/{$company->id}", identity($company, ['npwp' => '1234']))->assertSessionHasErrors('npwp');

    $this->patch("/settings/companies/{$company->id}", identity($company, ['legal_name' => 'Lama', 'version' => 1]))
        ->assertSessionHas('inertia.flash_data.toast.code', 'STALE_VERSION');
    expect($company->fresh()->legal_name)->toBe('CV Contoh Sentosa');
    unset($owner);
})->group('T-CO-01');

test('exactly one active default bank account', function () {
    companyOwner();
    $company = newCompany();
    $account = fn (array $o = []) => ['bank_name' => 'Bank Contoh', 'account_number' => '123 456-7890', 'account_holder' => 'CV Contoh Sentosa', 'branch' => null, 'is_default' => false, ...$o];

    $this->post("/settings/companies/{$company->id}/bank-accounts", $account())->assertSessionHasNoErrors();
    $this->post("/settings/companies/{$company->id}/bank-accounts", $account(['account_number' => '9876543210']))->assertSessionHasNoErrors();
    [$first, $second] = CompanyBankAccount::query()->where('company_id', $company->id)->orderBy('id')->get();
    expect($first->account_number)->toBe('1234567890')->and($first->is_default)->toBeTrue()->and($second->is_default)->toBeFalse();

    $this->post("/settings/companies/{$company->id}/bank-accounts", $account(['account_number' => '5555', 'is_default' => true]))->assertSessionHasNoErrors();
    expect(CompanyBankAccount::query()->where('company_id', $company->id)->where('is_default', true)->pluck('account_number')->all())->toBe(['5555']);

    $third = CompanyBankAccount::query()->where('account_number', '5555')->sole();
    $this->patch("/settings/companies/{$company->id}/bank-accounts/{$third->id}", $account(['account_number' => '5555', 'is_active' => false]))->assertSessionHasNoErrors();
    expect(CompanyBankAccount::query()->where('company_id', $company->id)->where('is_default', true)->where('is_active', true)->pluck('id')->all())->toBe([$first->id]);

    $this->post("/settings/companies/{$company->id}/bank-accounts", $account(['account_number' => '12ab']))->assertSessionHasErrors('account_number');

    expect(fn () => DB::table('company_bank_accounts')->where('id', $second->id)->update(['is_default' => true]))
        ->toThrow(QueryException::class);
})->group('T-CO-01');

test('another company\'s bank account is not found', function () {
    companyOwner();
    $company = newCompany();
    $other = newCompany(['code' => 'C002', 'legal_name' => 'PT Contoh Lain']);
    $this->post("/settings/companies/{$other->id}/bank-accounts", ['bank_name' => 'Bank', 'account_number' => '1234', 'account_holder' => 'PT', 'is_default' => true]);
    $foreign = CompanyBankAccount::query()->where('company_id', $other->id)->sole();

    $this->patch("/settings/companies/{$company->id}/bank-accounts/{$foreign->id}", ['bank_name' => 'X', 'account_number' => '1234', 'account_holder' => 'X', 'is_default' => true, 'is_active' => true])
        ->assertNotFound();
})->group('T-CO-01');

test('exactly one default signatory, with defaults per document type', function () {
    companyOwner();
    $company = newCompany();
    $sig = fn (array $o = []) => ['name' => 'Penanda Satu', 'position' => 'Direktur', 'is_default' => false, 'default_for_types' => [], ...$o];

    $this->post("/settings/companies/{$company->id}/signatories", $sig())->assertSessionHasNoErrors();
    $this->post("/settings/companies/{$company->id}/signatories", $sig(['name' => 'Penanda Dua', 'is_default' => true, 'default_for_types' => ['INV', 'KW']]))->assertSessionHasNoErrors();
    $rows = CompanySignatory::query()->where('company_id', $company->id)->orderBy('id')->get();

    expect($rows->where('is_default', true)->pluck('name')->all())->toBe(['Penanda Dua'])
        ->and($rows[1]->default_for_types)->toBe(['INV', 'KW']);

    $this->post("/settings/companies/{$company->id}/signatories", $sig(['default_for_types' => ['XX']]))->assertSessionHasErrors('default_for_types.0');
})->group('T-CO-01');

test('document texts and the stock rule are saved with the version check', function () {
    companyOwner();
    $company = newCompany();
    $payload = ['payment_terms_text' => 'Pembayaran 30 hari setelah tagihan.', 'due_days' => 45, 'quotation_validity_days' => 7,
        'po_title' => 'Surat Pesanan', 'stock_negative_allowed' => true, 'version' => $company->version];

    $this->put("/settings/companies/{$company->id}/document-texts", $payload)->assertSessionHasNoErrors();
    $company->refresh();
    expect([$company->due_days, $company->quotation_validity_days, $company->po_title, $company->stock_negative_allowed])
        ->toBe([45, 7, 'Surat Pesanan', true]);

    $this->put("/settings/companies/{$company->id}/document-texts", [...$payload, 'due_days' => 400, 'version' => $company->version])->assertSessionHasErrors('due_days');
    $this->put("/settings/companies/{$company->id}/document-texts", [...$payload, 'po_title' => 'Order', 'version' => $company->version])->assertSessionHasErrors('po_title');
})->group('T-CO-01');

test('a deactivated company is marked inactive but stays manageable and can be activated again', function () {
    $owner = companyOwner();
    $company = newCompany();

    $this->post("/settings/companies/{$company->id}/deactivate")
        ->assertSessionHas('inertia.flash_data.toast.message', 'CV Contoh Sentosa dinonaktifkan.');
    expect($company->fresh()->is_active)->toBeFalse();
    $this->post("/settings/companies/{$company->id}/deactivate")->assertStatus(409);

    // The new-project picker and its server check arrive with projects (S7); existing records keep the company.
    $this->get("/settings/companies/{$company->id}")->assertOk()
        ->assertInertia(fn ($page) => $page->where('availability.A-CO-12.visible', true)->where('availability.A-CO-09.visible', false));

    $this->post("/settings/companies/{$company->id}/activate")
        ->assertSessionHas('inertia.flash_data.toast.message', 'CV Contoh Sentosa diaktifkan.');
    expect($company->fresh()->is_active)->toBeTrue()
        ->and(ActivityLog::query()->whereIn('action', ['A-CO-09', 'A-CO-12'])->count())->toBe(2);
    unset($owner);
})->group('T-CO-01');
