<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyTaxSetting;
use App\Models\Document;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * A-CO-06 Simpan pengaturan pajak: a new version from its effective date; history is append-only (BR-20, BR-23). A version
 * may only start after the date of the company's last issued document (final, revised or void), so it never changes the tax
 * of an issued document or of a revision that keeps its original date (BR-23, JOGJA-GAP-023).
 */
class CompanyTaxSettingController extends Controller
{
    public function store(Request $request, Company $company): RedirectResponse
    {
        // A decimal comma ("11,5") is accepted and stored with a point.
        $request->merge(['ppn_rate' => str_replace(',', '.', trim((string) $request->input('ppn_rate')))]);
        $data = $request->validate([
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.Company::FIRST_TAX_DATE,
                Rule::unique('company_tax_settings', 'effective_from')->where('company_id', $company->id)],
            'is_pkp' => ['required', 'boolean'],
            'ppn_rate' => ['required', 'numeric', 'min:0', 'max:100', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
            'dpp_numerator' => ['required', 'integer', 'min:1', 'max:1000000'],
            'dpp_denominator' => ['required', 'integer', 'min:1', 'max:1000000'],
            'rounding' => ['required', Rule::in(['half_up', 'down'])],
        ], ['effective_from.unique' => __('companies.tax_date_taken')]);

        $lastIssued = Document::query()->where('company_id', $company->id)->where('status', '<>', 'draft')->max('document_date');
        if ($lastIssued !== null && $data['effective_from'] <= Carbon::parse($lastIssued)->toDateString()) {
            throw ValidationException::withMessages(['effective_from' => __('companies.tax_date_locked', [
                'date' => Carbon::parse($lastIssued)->locale('id')->translatedFormat('j F Y'),
            ])]);
        }

        $setting = CompanyTaxSetting::query()->create([
            ...$data,
            'ppn_rate' => number_format((float) $data['ppn_rate'], 2, '.', ''),
            'company_id' => $company->id,
            'created_by' => auth()->id(),
        ]);
        Activity::log('A-CO-06', $setting, collect($setting->only(['effective_from', 'is_pkp', 'ppn_rate', 'dpp_numerator', 'dpp_denominator', 'rounding']))
            ->map(fn ($v) => [null, $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v])->all(), companyId: $company->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-CO-06.success')]);

        return to_route('companies.show', [$company, 'tab' => 'pajak']);
    }
}
