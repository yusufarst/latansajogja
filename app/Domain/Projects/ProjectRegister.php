<?php

namespace App\Domain\Projects;

use App\Domain\Documents\DocumentPack;
use App\Enums\Capability;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Read-only projection for the project register. All counts start with the caller's authorized, filtered query. */
final class ProjectRegister
{
    public const PHASES = ['semua' => 'Semua', 'tawar' => 'Penawaran', 'kirim' => 'Pengiriman', 'serah' => 'Serah terima', 'tagih' => 'Tagihan', 'arsip' => 'Arsip'];

    // An archived row can still have a distinct stored state (cancelled, complete or paid).
    // Payment clears the open phase only if every bill is final, billed and settled.
    private const PHASE_SQL = <<<'SQL'
        case
          when projects.status in ('cancelled','completed','completed_with_note') then 'arsip'
          when exists (select 1 from invoices i left join invoice_balances b on b.invoice_id = i.id
            where i.project_id = projects.id and i.status <> 'void'
            group by i.project_id having bool_and(i.status = 'final' and i.billed_date is not null and coalesce(b.remaining,1) = 0)) then 'arsip'
          when exists (select 1 from invoices i where i.project_id=projects.id and i.status='final')
            or exists (select 1 from documents d where d.project_id=projects.id and d.type='BAST' and d.status='final') then 'tagih'
          when exists (select 1 from deliveries d where d.project_id=projects.id and d.kind='goods' and d.status='received') then 'serah'
          when projects.order_recorded_at is not null then 'kirim'
          else 'tawar'
        end
        SQL;

    /** @return array<string,int> */
    public static function group(Builder $query, string $phase, string $sort): array
    {
        $query->select('projects.*')->selectRaw(self::PHASE_SQL.' as project_phase');
        $counts = DB::query()->fromSub((clone $query)->toBase(), 'scoped')
            ->selectRaw('project_phase, count(*) as n')->groupBy('project_phase')->pluck('n', 'project_phase')->all();
        $counts['semua'] = array_sum($counts);
        if ($phase !== 'semua') {
            $query->whereRaw('('.self::PHASE_SQL.') = ?', [$phase]);
        }

        if ($sort === 'amount') {
            // BR-22: rank with the same date-effective tax calculation used to render the price.
            $totals = ProjectTotals::many((clone $query)->withoutEagerLoads()->select(['id', 'tax_mode', 'company_id'])->get());
            uasort($totals, fn ($a, $b) => $b->total <=> $a->total);
            if ($totals !== []) {
                $query->orderByRaw('array_position(?::bigint[],projects.id)', ['{'.implode(',', array_keys($totals)).'}']);
            }
        } elseif ($sort === 'title') {
            $query->orderByRaw('lower(projects.title)');
        }
        $query->orderByDesc('projects.updated_at')->orderByDesc('projects.id');

        return array_replace(array_fill_keys(array_keys(self::PHASES), 0), $counts);
    }

    /** Count each document type once, independent of its number of revisions or signed uploads.
     * @param  list<Project>  $projects
     * @return array<int,array{done:int,total:int}>
     */
    public static function progress(array $projects, User $user): array
    {
        $purchase = $user->hasCapability(Capability::PurchasesManage);
        $documents = DB::table('documents')->whereIn('project_id', array_column($projects, 'id'))
            ->whereIn('status', ['draft', 'final'])->when(! $purchase, fn ($query) => $query->where('type', '<>', 'PO'))
            ->selectRaw("project_id, type, bool_or(status='final') as done")->groupBy('project_id', 'type')->get()->groupBy('project_id');
        $result = [];
        foreach ($projects as $project) {
            $current = $documents->get($project->id, collect());
            $types = DocumentPack::shape($project->pack ?? [])['types'];
            $expected = array_unique([...$types, ...$current->pluck('type')->all()]);
            $result[$project->id] = [
                'done' => $current->where('done', true)->count(),
                'total' => count($purchase ? $expected : array_diff($expected, ['PO'])),
            ];
        }

        return $result;
    }
}
