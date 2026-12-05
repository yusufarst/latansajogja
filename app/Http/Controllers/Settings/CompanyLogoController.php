<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Support\Activity;
use App\Support\CompanyImages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** A-CO-03 Unggah logo: PNG, JPG or WebP up to 2 MB, re-encoded; drafts use it, finals keep their pinned version. */
class CompanyLogoController extends Controller
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public function store(Request $request, Company $company): RedirectResponse
    {
        $request->validate(['logo' => ['required', 'file']], ['logo.required' => __('companies.image_invalid')]);
        $sha = CompanyImages::store($company, $request->file('logo'), 'logo', self::MAX_BYTES, __('companies.image_invalid'));

        if ($sha !== $company->logo_sha256) {
            $before = $company->logo_sha256;
            $company->forceFill(['logo_sha256' => $sha])->save();
            Activity::log('A-CO-03', $company, ['logo_sha256' => [$before, $sha]], companyId: $company->id);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-CO-03.success')]);

        return to_route('companies.show', $company);
    }
}
