<?php

namespace App\Domain\Documents;

use App\Models\Attachment;
use App\Models\Invoice;
use App\Models\Project;
use Carbon\CarbonImmutable;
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
 * - **Kuitansi Pembayaran (KWP)** is one per active payment with cash of a final invoice (JOGJA-GAP-021): the pack asks
 *   for a final receipt of every such payment when it ticks the type, and for nothing else: a voided payment, a payment
 *   of deductions only (no money arrived) and an invoice nobody paid yet need none, so a settled project never waits
 *   for a receipt that cannot be made.
 * - **BAST and BAPB** carry a delivery scope (docs/09 DOC-08): a final record is needed and every received delivery
 *   must be in the scope of a final record of the type.
 * - **Every other type**: a final document of the type.
 * - **Uploads**: an upload of the kind on the project, or for a company kind on the issuing company; the Faktur pajak
 *   upload also asks for the NSFP of every final invoice with PPN (A-INV-07, JOGJA-GAP-007).
 *
 * Pure reads in grouped queries (never one per project), so a list of projects costs a fixed number of queries.
 */
final class PackCompleteness
{
    /** The types answered per final invoice. */
    private const PER_INVOICE = ['KW', 'LKW', 'SPP'];

    /** The type answered per payment. */
    private const PER_PAYMENT = 'KWP';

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
        // KWP: the active payments with cash, in the order they were received.
        $payments = in_array(true, array_map(fn (array $p) => in_array(self::PER_PAYMENT, $p[1]['types'], true), $packs), true)
            ? DB::table('payments')->whereIn('project_id', $ids)->where('status', 'active')->where('cash_amount', '>', 0)
                ->orderBy('received_date')->orderBy('id')->get(['id', 'project_id', 'invoice_id', 'received_date', 'cash_amount'])->groupBy('project_id')
            : collect();
        // The same files as the ZIP: internal purchase evidence never completes a pack.
        $projectKinds = Attachment::query()->clientFacing()->whereIn('project_id', $ids)->select('project_id', 'kind')->distinct()->toBase()->get()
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
                if ($code === self::PER_PAYMENT) {
                    $answered = $docs->where('type', $code)->where('source_type', 'payment')->pluck('source_id')->map(fn ($v) => (int) $v)->all();
                    foreach ($payments->get($id, collect()) as $payment) {
                        $invoice = $finalInvoices->firstWhere('id', (int) $payment->invoice_id);
                        if ($invoice !== null && ! in_array((int) $payment->id, $answered, true)) {
                            $missing[] = ['key' => $code.':payment:'.$payment->id, 'kind' => 'document', 'label' => $label.' ('.self::describe($invoice, $payment).')'];
                        }
                    }

                    continue;
                }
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
                // JOGJA-GAP-007: one Faktur Pajak per final invoice with PPN, recorded by its NSFP (A-INV-07).
                if ($kind === 'faktur_pajak') {
                    foreach ($finalInvoices as $invoice) {
                        if ((int) $invoice->ppn > 0 && $invoice->tax_invoice_number === null) {
                            $missing[] = ['key' => 'tax_invoice:'.$invoice->id, 'kind' => 'upload', 'label' => 'Nomor faktur pajak ('.$invoice->label().')'];
                        }
                    }
                }
            }
            $out[$id] = $missing;
        }

        return $out;
    }

    /** `Termin 1, 08-06-2026, Rp 6.000.000`: which payment a missing receipt is for. */
    public static function describe(Invoice $invoice, object $payment): string
    {
        return $invoice->label().', '.CarbonImmutable::parse((string) $payment->received_date)->format('d-m-Y').', Rp '.number_format((int) $payment->cash_amount, 0, ',', '.');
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
