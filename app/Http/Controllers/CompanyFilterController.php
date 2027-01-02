<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * A-DASH-02 *Pilih perusahaan*: stores the user's company filter, `all` or one company in scope. Lists and figures
 * follow it; it is a personal preference, so it does not move the user's version and writes no business activity.
 */
class CompanyFilterController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $value = $request->input('company');
        if ($value !== 'all' && ! (is_scalar($value) && ctype_digit((string) $value) && in_array((int) $value, $user->companyIds(), true))) {
            throw ValidationException::withMessages(['company' => __('companies.filter_out_of_scope')]);
        }
        $companyId = $value === 'all' ? null : (int) $value;
        User::query()->whereKey($user->id)->update(['company_filter_id' => $companyId]);
        // The signed-in model of this request follows the stored value without being marked as changed.
        $user->setAttribute('company_filter_id', $companyId);
        $user->syncOriginalAttribute('company_filter_id');

        $label = $companyId === null ? null : Company::query()->whereKey($companyId)->first(['code', 'legal_name']);
        Inertia::flash('toast', ['type' => 'success', 'message' => $label === null
            ? __('companies.filter_all')
            : str_replace('{perusahaan}', "{$label->code} · {$label->legal_name}", __('companies.filter_one'))]);

        return redirect()->to(self::returnTo($request), 303);
    }

    /**
     * The page the user switched on, without its own `company` and `page` parameters so the list follows the new
     * choice from page 1. Only a path of this host is followed; anything else goes to Beranda.
     */
    private static function returnTo(Request $request): string
    {
        $referer = parse_url((string) $request->headers->get('referer'));
        $path = (string) ($referer['path'] ?? '');
        $host = $referer['host'] ?? null;
        if (($host !== null && $host !== $request->getHost()) || ! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return '/dashboard';
        }
        // A different company cannot keep the previous project's editor or detail on screen.
        if (preg_match('~^/(?:projects/\d+|documents/\d+|deliveries/\d+|purchases/(?:create|\d+))(?:/|$)~D', $path)) {
            return route('projects.index', [], false);
        }
        $query = [];
        parse_str((string) ($referer['query'] ?? ''), $query);
        unset($query['company'], $query['page']);

        return $path.($query === [] ? '' : '?'.http_build_query($query));
    }
}
