<?php

namespace App\Domain\Dashboard;

use App\Models\Company;
use Illuminate\Support\Facades\DB;

/**
 * The first-run checklist of the owner's Beranda (journey J1, docs/04 §8.2): per company in scope, the five things a
 * letterhead needs. A company drops out once all five are done; with none left the checklist is not shown.
 */
final class SetupChecklist
{
    /**
     * @param  list<int>  $companyIds
     * @return list<array{id: int, code: string, name: string, done: int, steps: list<array{key: string, label: string, done: bool, href: string}>}>
     */
    public static function for(array $companyIds): array
    {
        $companies = Company::query()->whereIn('id', $companyIds)->where('is_active', true)->orderBy('code')->get();
        if ($companies->isEmpty()) {
            return [];
        }
        $banks = DB::table('company_bank_accounts')->whereIn('company_id', $companyIds)->where('is_active', true)->distinct()->pluck('company_id')->flip();
        $signatories = DB::table('company_signatories')->whereIn('company_id', $companyIds)->where('is_active', true)->distinct()->pluck('company_id')->flip();
        $taxes = DB::table('company_tax_settings')->whereIn('company_id', $companyIds)->distinct()->pluck('company_id')->flip();

        $out = [];
        foreach ($companies as $company) {
            $href = route('companies.show', $company, false);
            $steps = [
                ['key' => 'identity', 'label' => 'Identitas dan logo', 'done' => trim((string) $company->address) !== '' && $company->logo_sha256 !== null, 'href' => $href],
                ['key' => 'bank', 'label' => 'Rekening bank', 'done' => $banks->has($company->id), 'href' => $href],
                ['key' => 'signatory', 'label' => 'Penanda tangan', 'done' => $signatories->has($company->id), 'href' => $href],
                ['key' => 'tax', 'label' => 'Pajak', 'done' => $taxes->has($company->id), 'href' => $href],
                ['key' => 'texts', 'label' => 'Teks dan aturan dokumen', 'done' => trim((string) $company->payment_terms_text) !== '', 'href' => $href],
            ];
            $done = count(array_filter($steps, fn (array $s) => $s['done']));
            if ($done < count($steps)) {
                $out[] = ['id' => $company->id, 'code' => $company->code, 'name' => $company->legal_name, 'done' => $done, 'steps' => $steps];
            }
        }

        return $out;
    }
}
