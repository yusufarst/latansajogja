<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Support\Activity;
use App\Support\Copy;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** A-CO-09 Nonaktifkan perusahaan and A-CO-12 Aktifkan perusahaan (BR-05). */
class CompanyActivationController extends Controller
{
    public function destroy(Company $company): RedirectResponse
    {
        abort_unless($company->is_active, 409);
        $company->forceFill(['is_active' => false])->save();
        Activity::log('A-CO-09', $company, ['is_active' => [true, false]], companyId: $company->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-CO-09', 'success', ['perusahaan' => $company->legal_name])]);

        return to_route('companies.show', $company);
    }

    public function store(Company $company): RedirectResponse
    {
        abort_if($company->is_active, 409);
        $company->forceFill(['is_active' => true])->save();
        Activity::log('A-CO-12', $company, ['is_active' => [false, true]], companyId: $company->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => Copy::action('A-CO-12', 'success', ['perusahaan' => $company->legal_name])]);

        return to_route('companies.show', $company);
    }
}
