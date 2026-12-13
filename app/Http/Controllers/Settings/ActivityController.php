<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use App\Support\ActivityPresenter;
use App\Support\BusinessDate;
use App\Support\CompanyFilter;
use App\Support\Listing;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A-AUD-01 S-74 *Riwayat aktivitas* (`audit.view`, owner only): every activity entry of every company and user, newest
 * first, 25 per page, filtered by user, company, action type and a WIB date range. The log is append-only and this page
 * only reads it: nothing here writes, not even an entry of its own.
 *
 * A filter value that is not one of the options, or not a valid date, is ignored (the list is never an error page).
 */
class ActivityController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $users = User::query()->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $companies = Company::query()->orderBy('code')->orderBy('id')->get(['id', 'code', 'legal_name']);
        $actions = ActivityLog::query()->distinct()->pluck('action')
            ->map(fn (string $action) => ['value' => $action, 'label' => ActivityPresenter::label($action)])
            ->sortBy(fn (array $option) => mb_strtolower($option['label']).' '.$option['value'])->values();

        $userId = self::optionId($request->query('user'), $users->pluck('id')->all());
        $companyId = CompanyFilter::effective($request) ?: null;
        $action = is_string($request->query('action')) && $actions->contains('value', $request->query('action')) ? $request->query('action') : null;
        $from = self::date($request->query('from'));
        $to = self::date($request->query('to'));

        $query = ActivityLog::query()->with('user:id,name');
        if ($userId !== null) {
            $query->where('user_id', $userId);
        }
        if ($companyId !== null) {
            $query->where('company_id', $companyId);
        }
        if ($action !== null) {
            $query->where('action', $action);
        }
        // Business dates are WIB days (docs/02 §7); the log keeps UTC timestamps.
        if ($from !== '') {
            $query->where('occurred_at', '>=', CarbonImmutable::parse($from, BusinessDate::TIMEZONE)->startOfDay()->utc());
        }
        if ($to !== '') {
            $query->where('occurred_at', '<', CarbonImmutable::parse($to, BusinessDate::TIMEZONE)->addDay()->startOfDay()->utc());
        }
        $query->orderByDesc('occurred_at')->orderByDesc('id');

        $page = Listing::page($query, $request, fn (ActivityLog $entry) => $entry);
        $byCompany = $companies->keyBy('id');
        $projects = Project::query()->whereIn('id', array_filter(array_map(fn (ActivityLog $e) => $e->project_id, $page['data'])))
            ->get(['id', 'number'])->keyBy('id');

        return Inertia::render('settings/activity', [
            'entries' => [
                'data' => array_map(fn (ActivityLog $entry) => [
                    ...ActivityPresenter::present($entry),
                    'company' => $entry->company_id === null ? null : $byCompany->get($entry->company_id)?->only(['id', 'code', 'legal_name']),
                    'project' => ($project = $projects->get($entry->project_id)) === null ? null : [
                        'id' => $project->id,
                        'number' => $project->number,
                        'href' => route('projects.activity', $project, false),
                    ],
                ], $page['data']),
                'meta' => $page['meta'],
            ],
            'filters' => ['user' => $userId, 'company' => $companyId, 'action' => $action, 'from' => $from, 'to' => $to],
            'userOptions' => $users->map(fn (User $u) => $u->only(['id', 'name']))->values()->all(),
            'companyOptions' => $companies->map(fn (Company $c) => $c->only(['id', 'code', 'legal_name']))->values()->all(),
            'actionOptions' => $actions->all(),
        ]);
    }

    /** A positive id of the query string that is one of the options, else null. */
    private static function optionId(mixed $value, array $ids): ?int
    {
        if (! is_string($value) || preg_match('/^[1-9]\d{0,17}$/D', $value) !== 1) {
            return null;
        }

        return in_array((int) $value, $ids, true) ? (int) $value : null;
    }

    /** A valid `Y-m-d` date of the query string, else ''. */
    private static function date(mixed $value): string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) === 1
            && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)) ? $value : '';
    }
}
