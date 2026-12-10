<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * The company filter (A-DASH-02, SC-03): it narrows what a user sees, never widens it. A page reads the explicit
 * `company` query parameter (a deep link such as a Beranda row) and otherwise the user's stored choice; either only
 * counts while the company is still in the user's scope.
 */
final class CompanyFilter
{
    /** The `company` query parameter when it names a company in scope, else 0. */
    public static function explicit(Request $request): int
    {
        $id = (int) $request->query('company', 0);

        return $id > 0 && in_array($id, $request->user()->companyIds(), true) ? $id : 0;
    }

    /** The stored choice of the user while it is in scope, else 0 (all companies in scope). */
    public static function stored(User $user): int
    {
        $id = (int) ($user->company_filter_id ?? 0);

        return $id > 0 && in_array($id, $user->companyIds(), true) ? $id : 0;
    }

    /** The company a page narrows to: the explicit parameter, else the stored choice, else 0 (all). */
    public static function effective(Request $request): int
    {
        return self::explicit($request) ?: self::stored($request->user());
    }

    /**
     * The companies a page may read: the filter's company, or every company in scope.
     *
     * @return list<int>
     */
    public static function ids(Request $request): array
    {
        $id = self::effective($request);

        return $id > 0 ? [$id] : $request->user()->companyIds();
    }
}
