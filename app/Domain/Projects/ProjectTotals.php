<?php

namespace App\Domain\Projects;

use App\Domain\Money\TaxCalculator;
use App\Domain\Money\TaxResult;
use App\Domain\Money\TaxSettings;
use App\Models\Company;
use App\Models\Project;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;

/**
 * *Nilai proyek* (01-PRODUCT §6): the items under the project's tax mode (BR-22) with the company's tax settings
 * effective today. Computed when shown, never stored (docs/03-DATABASE.md §5).
 */
final class ProjectTotals
{
    public static function of(Project $project): TaxResult
    {
        $subtotal = (int) DB::table('project_items')->where('project_id', $project->id)->sum('amount');

        return TaxCalculator::compute($subtotal, $project->tax_mode, self::settings($project->company_id));
    }

    /**
     * @param  iterable<Project>  $projects
     * @return array<int, TaxResult> By project ID.
     */
    public static function many(iterable $projects): array
    {
        $list = [];
        foreach ($projects as $project) {
            $list[$project->id] = $project;
        }
        if ($list === []) {
            return [];
        }
        $subtotals = DB::table('project_items')->whereIn('project_id', array_keys($list))
            ->groupBy('project_id')->selectRaw('project_id, sum(amount) as subtotal')->pluck('subtotal', 'project_id');

        $settings = [];
        $out = [];
        foreach ($list as $id => $project) {
            $tax = $settings[$project->company_id] ??= self::settings($project->company_id);
            $out[$id] = TaxCalculator::compute((int) ($subtotals[$id] ?? 0), $project->tax_mode, $tax);
        }

        return $out;
    }

    public static function settings(int $companyId): TaxSettings
    {
        return Company::query()->findOrFail($companyId)->taxOn(BusinessDate::today());
    }
}
