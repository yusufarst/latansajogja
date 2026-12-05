<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Numbering\DocumentNumber;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanySignatory;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** A-CO-05 Simpan penanda tangan: one active default, optional default per document type; deactivate, never delete. */
class CompanySignatoryController extends Controller
{
    public function store(Request $request, Company $company): RedirectResponse
    {
        $data = $this->validated($request, creating: true);
        DB::transaction(function () use ($company, $data) {
            Company::query()->whereKey($company->id)->lock('for no key update')->first();
            $signatory = new CompanySignatory([...$data, 'is_active' => true]);
            $signatory->company_id = $company->id;
            $hasDefault = $company->signatories()->where('is_default', true)->where('is_active', true)->exists();
            $signatory->is_default = $data['is_default'] || ! $hasDefault;
            if ($signatory->is_default) {
                $company->signatories()->where('is_default', true)->update(['is_default' => false]);
            }
            $signatory->save();
            Activity::log('A-CO-05', $signatory, ['name' => [null, $signatory->name], 'is_default' => [null, $signatory->is_default]], companyId: $company->id);
        });

        return $this->done($company);
    }

    public function update(Request $request, Company $company, CompanySignatory $signatory): RedirectResponse
    {
        abort_unless($signatory->company_id === $company->id, 404);
        $data = $this->validated($request, creating: false);
        DB::transaction(function () use ($company, $signatory, $data) {
            Company::query()->whereKey($company->id)->lock('for no key update')->first();
            $before = $signatory->default_for_types;
            $signatory->fill($data);
            if (! $signatory->is_active) {
                $signatory->is_default = false;
            }
            if ($signatory->is_default) {
                $company->signatories()->whereKeyNot($signatory->id)->where('is_default', true)->update(['is_default' => false]);
            }
            $changes = Activity::diff($signatory, ['name', 'position', 'is_default', 'is_active']);
            if ($before !== $signatory->default_for_types) {
                $changes['default_for_types'] = [$before, $signatory->default_for_types];
            }
            $signatory->save();
            if (! $company->signatories()->where('is_default', true)->where('is_active', true)->exists()) {
                $company->signatories()->where('is_active', true)->orderBy('id')->limit(1)->update(['is_default' => true]);
            }
            if ($changes !== []) {
                Activity::log('A-CO-05', $signatory, $changes, companyId: $company->id);
            }
        });

        return $this->done($company);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'position' => ['required', 'string', 'max:255'],
            'is_default' => ['required', 'boolean'],
            'default_for_types' => ['present', 'array'],
            'default_for_types.*' => ['string', 'distinct', Rule::in(array_keys(DocumentNumber::CODES))],
            ...($creating ? [] : ['is_active' => ['required', 'boolean']]),
        ]);
        $data['default_for_types'] = array_values($data['default_for_types'] ?? []);

        return $data;
    }

    private function done(Company $company): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-CO-05.success')]);

        return to_route('companies.show', [$company, 'tab' => 'penanda-tangan']);
    }
}
