<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyBankAccount;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** A-CO-04 Simpan rekening bank: exactly one active default per company; deactivate instead of delete. */
class CompanyBankAccountController extends Controller
{
    public function store(Request $request, Company $company): RedirectResponse
    {
        $data = $this->validated($request, creating: true);
        DB::transaction(function () use ($company, $data) {
            Company::query()->whereKey($company->id)->lock('for no key update')->first();
            $account = new CompanyBankAccount([...$data, 'is_active' => true]);
            $account->company_id = $company->id;
            $hasDefault = $company->bankAccounts()->where('is_default', true)->where('is_active', true)->exists();
            $account->is_default = $data['is_default'] || ! $hasDefault;
            if ($account->is_default) {
                $company->bankAccounts()->where('is_default', true)->update(['is_default' => false]);
            }
            $account->save();
            Activity::log('A-CO-04', $account, ['account_number' => [null, $account->account_number], 'is_default' => [null, $account->is_default]], companyId: $company->id);
        });

        return $this->done($company);
    }

    public function update(Request $request, Company $company, CompanyBankAccount $account): RedirectResponse
    {
        abort_unless($account->company_id === $company->id, 404);
        $data = $this->validated($request, creating: false);
        DB::transaction(function () use ($company, $account, $data) {
            Company::query()->whereKey($company->id)->lock('for no key update')->first();
            $account->fill($data);
            if (! $account->is_active) {
                $account->is_default = false;
            }
            if ($account->is_default) {
                $company->bankAccounts()->whereKeyNot($account->id)->where('is_default', true)->update(['is_default' => false]);
            }
            $changes = Activity::diff($account, ['bank_name', 'account_number', 'account_holder', 'branch', 'is_default', 'is_active']);
            $account->save();
            // The default moves to the oldest other active account when the default is switched off.
            if (! $company->bankAccounts()->where('is_default', true)->where('is_active', true)->exists()) {
                $company->bankAccounts()->where('is_active', true)->orderBy('id')->limit(1)->update(['is_default' => true]);
            }
            if ($changes !== []) {
                Activity::log('A-CO-04', $account, $changes, companyId: $company->id);
            }
        });

        return $this->done($company);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $request->merge(['account_number' => preg_replace('/[\s.\-]+/', '', (string) $request->input('account_number'))]);

        return $request->validate([
            'bank_name' => ['required', 'string', 'max:100'],
            'account_number' => ['required', 'regex:/^[0-9]{4,34}$/'],
            'account_holder' => ['required', 'string', 'max:255'],
            'branch' => ['nullable', 'string', 'max:100'],
            'is_default' => ['required', 'boolean'],
            ...($creating ? [] : ['is_active' => ['required', 'boolean']]),
        ], ['account_number.regex' => __('companies.account_number_format')]);
    }

    private function done(Company $company): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-CO-04.success')]);

        return to_route('companies.show', [$company, 'tab' => 'rekening']);
    }
}
