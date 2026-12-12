<?php

namespace App\Domain\Documents;

use App\Models\Attachment;
use App\Models\Invoice;
use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the saved pack of a project still misses (A-DOC-01, BR-90): the one reading behind *Dokumen proyek* (S-28), the
 * pack check of *Selesaikan proyek* (S-27) and rule 11 of the next steps on Beranda, so the three never disagree.
 *
 * - **Invoice / Nota** are two layouts of one invoice (docs/09 §1): a final document of either layout answers the row.
 * - **Kuitansi, Lampiran Kuitansi and SPP** are one per invoice: every final invoice needs its own final document; while
 *   no invoice is final the row waits for one. An SPP is not asked for an invoice with nothing left to pay (S-28 cannot
 *   make one: *Sisa tagihan sudah nol, jadi tidak ada yang diminta.*).
 * - **BAST and BAPB** carry a delivery scope (docs/09 DOC-08): a final record is needed and every received delivery
 *   must be in the scope of a final record of the type.
 * - **Every other type**: a final document of the type.
 * - **Uploads**: an upload of the kind on the project, or for a company kind on the issuing company.
 *
 * Pure reads in grouped queries (never one per project), so a list of projects costs a fixed number of queries.
 */
final class PackCompleteness
{
    /** The types answered per final invoice. */
    private const PER_INVOICE = ['KW', 'LKW', 'SPP'];

    /** @return list<array{key: string, kind: string, label: string}> */
    public static function missing(Project $project): array
    {
        return self::many([$project])[$project->id] ?? [];
    }

    /**
     * @param  iterable<Project>  $projects
     * @return array<int, list<array{key: string, kind: string, label: string}>> by project ID; a project without a saved pack misses nothing
     */
    public static function many(iterable $projects): array
    {
        $packs = [];
        foreach ($projects as $project) {
            if (is_array($project->pack)) {
                $packs[$project->id] = [$project, DocumentPack::shape($project->pack)];
            }
        }
        if ($packs === []) {
            return [];
        }
        $ids = array_keys($packs);

        $finals = DB::table('documents')->whereIn('project_id', $ids)->where('status', 'final')
            ->get(['id', 'project_id', 'type', 'source_type', 'source_id'])->groupBy('project_id');
        $covered = DB::table('document_deliveries as dd')->join('documents as d', 'd.id', '=', 'dd.document_id')
            ->whereIn('d.project_id', $ids)->where('d.status', 'final')->whereIn('d.type', DocumentScope::TYPES)
            ->get(['d.project_id', 'd.type', 'dd.delivery_id'])->groupBy('project_id');
        $received = DB::table('deliveries')->whereIn('project_id', $ids)->where('status', 'received')
            ->get(['id', 'project_id'])->groupBy('project_id');
        $invoices = Invoice::query()->whereIn('project_id', $ids)->where('status', 'final')->orderBy('id')->get()->groupBy('project_id');
        $remaining = DB::table('invoice_balances')->whereIn('project_id', $ids)->pluck('remaining', 'invoice_id');
        $projectKinds = DB::table('attachments')->whereIn('project_id', $ids)->select('project_id', 'kind')->distinct()->get()
            ->groupBy('project_id')->map(fn (Collection $rows) => $rows->pluck('kind')->all());
        $companyIds = collect($packs)->map(fn (array $p) => $p[0]->company_id)->unique()->values()->all();
        $companyKinds = DB::table('attachments')->whereNull('project_id')->whereIn('company_id', $companyIds)->select('company_id', 'kind')->distinct()->get()
            ->groupBy('company_id')->map(fn (Collection $rows) => $rows->pluck('kind')->all());
        $uploadLabels = DocumentPack::uploadLabels();

        $out = [];
        foreach ($packs as $id => [$project, $pack]) {
            /** @var Collection<int, object> $docs */
            $docs = $finals->get($id, collect());
            /** @var Collection<int, Invoice> $finalInvoices */
            $finalInvoices = $invoices->get($id, collect());
            $missing = [];
            foreach ($pack['types'] as $code) {
                $label = DocumentType::of($code)->label;
                if (in_array($code, self::PER_INVOICE, true)) {
                    if ($finalInvoices->isEmpty()) {
                        $missing[] = ['key' => $code, 'kind' => 'document', 'label' => $label];

                        continue;
                    }
                    $answered = self::answeredInvoices($code, $docs);
                    foreach ($finalInvoices as $invoice) {
                        if ($code === 'SPP' && (int) ($remaining[$invoice->id] ?? 0) <= 0) {
                            continue;
                        }
                        if (! in_array($invoice->id, $answered, true)) {
                            $missing[] = ['key' => $code.':'.$invoice->id, 'kind' => 'document', 'label' => $label.' ('.$invoice->label().')'];
                        }
                    }

                    continue;
                }
                $types = in_array($code, ['INV', 'NOTA'], true) ? ['INV', 'NOTA'] : [$code];
                if (! $docs->contains(fn (object $d) => in_array($d->type, $types, true))) {
                    $missing[] = ['key' => $code, 'kind' => 'document', 'label' => $label];

                    continue;
                }
                if (in_array($code, DocumentScope::TYPES, true)) {
                    $inScope = $covered->get($id, collect())->where('type', $code)->pluck('delivery_id')->map(fn ($v) => (int) $v)->all();
                    $uncovered = $received->get($id, collect())->reject(fn (object $d) => in_array((int) $d->id, $inScope, true))->count();
                    if ($uncovered > 0) {
                        $missing[] = ['key' => $code, 'kind' => 'document', 'label' => $label.' ('.$uncovered.' pengiriman belum tercakup)'];
                    }
                }
            }
            foreach ($pack['uploads'] as $kind) {
                $have = array_key_exists($kind, Attachment::COMPANY_KINDS) ? ($companyKinds[$project->company_id] ?? []) : ($projectKinds[$id] ?? []);
                if (! in_array($kind, $have, true)) {
                    $missing[] = ['key' => 'upload:'.$kind, 'kind' => 'upload', 'label' => $uploadLabels[$kind] ?? $kind];
                }
            }
            $out[$id] = $missing;
        }

        return $out;
    }

    /**
     * The invoices that have a final document of a per-invoice type: a Kuitansi or SPP names its invoice, a Lampiran
     * names its Kuitansi.
     *
     * @param  Collection<int, object>  $docs  the final documents of one project
     * @return list<int>
     */
    private static function answeredInvoices(string $code, Collection $docs): array
    {
        if ($code !== 'LKW') {
            return $docs->where('type', $code)->where('source_type', 'invoice')->pluck('source_id')->map(fn ($v) => (int) $v)->values()->all();
        }
        $kuitansi = $docs->where('type', 'KW')->mapWithKeys(fn (object $d) => [(int) $d->id => (int) $d->source_id]);

        return $docs->where('type', 'LKW')->where('source_type', 'kuitansi')
            ->map(fn (object $d) => $kuitansi[(int) $d->source_id] ?? null)->filter()->values()->all();
    }
}
