<?php

namespace App\Domain\Billing;

use App\Domain\Deliveries\DeliveryProgress;
use App\Domain\Documents\DriftDetector;
use App\Domain\Projects\ProjectTotals;
use App\Enums\Capability;
use App\Http\Controllers\AttachmentController;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\CompanyBankAccount;
use App\Models\Delivery;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentDeduction;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\User;
use App\Support\Availability;
use App\Support\BusinessDate;
use App\Support\Copy;
use App\Support\Quantity;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * The payload of S-26 *Tagihan & Pembayaran* (A-PRJ-13 stage `billing`): the figures of the project's billing, every
 * invoice with its documents, billing mark, payments and the availability of each action (VR-01, VR-02), and what the
 * invoice form and the payment dialog offer (kinds, eligible deliveries, bank accounts). Money is integer rupiah (BR-14);
 * the derived payment status and *Terlambat* are computed here, never stored (BR-64, BR-71).
 */
final class BillingStage
{
    private const DEPENDENT_LABELS = ['KW' => 'Kuitansi', 'LKW' => 'Lampiran Kuitansi', 'SPP' => 'Surat Permintaan Pembayaran'];

    /** @return array<string, mixed> */
    public static function for(Project $project, User $user): array
    {
        $manage = $user->hasCapability(Capability::BillingManage);
        $writeOff = $user->hasCapability(Capability::ReceivablesWriteoff);
        $documentsManage = $user->hasCapability(Capability::ProjectsManage);
        $running = $project->status->value === 'active';
        $cancelled = $project->status->value === 'cancelled';
        $today = BusinessDate::today();

        $invoices = Invoice::query()->where('project_id', $project->id)
            ->with(['bankAccount', 'deliveries', 'payments.deductions', 'payments.bankAccount', 'payments.proof.uploader:id,name'])
            ->orderBy('id')->get();
        $balances = InvoiceBalances::many($invoices->pluck('id')->map(fn ($id) => (int) $id)->all());
        $documents = self::documents($project, $invoices);
        $receipts = self::receipts($project);
        $settledKuitansi = PaymentReceipts::settledKuitansiOf($invoices->where('status', 'final')->pluck('id')->map(fn ($id) => (int) $id)->all());

        $projectValue = ProjectTotals::of($project)->total;
        $remaining = BillingFigures::remaining($project);
        $rows = $invoices->map(fn (Invoice $invoice) => self::invoice($invoice, $balances->get($invoice->id), $documents->get($invoice->id, []), [
            'manage' => $manage, 'write_off' => $writeOff, 'documents' => $documentsManage, 'cancelled' => $cancelled,
        ], $today, $receipts, $settledKuitansi->get($invoice->id)))->values()->all();

        $finals = collect($rows)->where('status', 'final');
        $summary = [
            'project_value' => $projectValue,
            'delivered_value' => BillingFigures::deliveredTotal($project),
            'invoiced' => (int) $finals->sum('total'),
            'reserved' => (int) collect($rows)->where('status', 'draft')->sum('total'),
            'remaining_to_invoice' => $remaining,
            'not_billed' => (int) $finals->where('billed_date', null)->sum('total'),
            'receivable' => (int) $finals->where('billed_date', '!=', null)->sum('remaining'),
            'overdue' => (int) $finals->filter(fn (array $i) => $i['overdue_days'] > 0)->sum('remaining'),
            'cash_in' => (int) $finals->sum('cash_in'),
            'deductions' => (int) $finals->sum('deductions'),
            'write_off' => (int) $finals->sum('write_off'),
        ];

        $counting = BillingFigures::counting($project->id);
        $banks = CompanyBankAccount::query()->where('company_id', $project->company_id)->where('is_active', true)
            ->orderByDesc('is_default')->orderBy('id')->get();
        $canCreate = ! $cancelled;
        $createReason = null;
        if ($canCreate && ! $running) {
            $createReason = __('billing.project_not_running');
        } elseif ($canCreate && $remaining <= 0) {
            $createReason = Copy::action('A-INV-01', 'disabled_reason');
        }

        return [
            'summary' => $summary,
            'invoices' => $rows,
            'today' => $today,
            'form' => [
                'kinds' => Invoice::KIND_LABELS,
                'layouts' => Invoice::LAYOUT_LABELS,
                'full_allowed' => $counting->isEmpty(),
                'next_termin_no' => ((int) $counting->where('kind', 'termin')->max('termin_no')) + 1,
                'remaining' => $remaining,
                'project_value' => $projectValue,
                'delivered_value' => $summary['delivered_value'],
                'deliveries' => self::eligibleDeliveries($project),
                'banks' => $banks->map(fn (CompanyBankAccount $b) => self::bank($b))->values()->all(),
                'default_bank_id' => $banks->first()?->id,
                'due_days' => (int) (Company::query()->whereKey($project->company_id)->value('due_days') ?? 30),
            ],
            'payment' => [
                'methods' => Payment::METHOD_LABELS,
                'deduction_types' => array_diff_key(Payment::DEDUCTION_LABELS, ['penghapusan' => true]),
                'banks' => $banks->map(fn (CompanyBankAccount $b) => self::bank($b))->values()->all(),
            ],
            'availability' => [
                'A-INV-01' => ! $manage || ! $canCreate ? Availability::hidden()
                    : ($createReason === null ? Availability::enabled() : Availability::disabled('A-INV-01', $createReason)),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function invoice(Invoice $invoice, ?object $balance, array $documents, array $can, string $today, Collection $receipts, ?Document $settledKuitansi): array
    {
        $final = $invoice->status === 'final';
        $total = (int) $invoice->total;
        $cash = (int) ($balance->cash_in ?? 0);
        $deductions = (int) ($balance->deductions ?? 0);
        $writeOff = (int) ($balance->write_off ?? 0);
        $settled = (int) ($balance->settled ?? 0);
        $remaining = $final ? (int) ($balance->remaining ?? $total) : $total;
        $paymentStatus = $final ? (string) ($balance->payment_status ?? 'unpaid') : null;
        $overdue = $final ? InvoiceBalances::overdueDays($invoice->due_date?->toDateString(), $remaining, $today) : 0;
        $activePayments = $invoice->payments->where('status', 'active')->count();
        $billed = $invoice->billed_date !== null;

        $payments = $invoice->payments->sortBy([['received_date', 'asc'], ['id', 'asc']])->values()
            ->map(fn (Payment $p) => self::payment($p, $can['manage'], $can['write_off'], $final && ! $can['cancelled'], $receipts->get($p->id), $settledKuitansi))->all();

        $mainDocument = $documents['main'] ?? null;
        $dependents = [];
        if ($final) {
            foreach (['KW', 'SPP'] as $type) {
                $document = $documents[$type] ?? null;
                $create = match (true) {
                    ! $can['documents'] || $can['cancelled'] || $document !== null => Availability::hidden(),
                    $type === 'SPP' && $remaining <= 0 => Availability::disabled('A-DOC-02', 'Sisa tagihan sudah nol, jadi tidak ada yang diminta.'),
                    default => Availability::enabled(),
                };
                $dependents[] = [
                    'type' => $type,
                    'label' => self::DEPENDENT_LABELS[$type],
                    'create_label' => Copy::action('A-DOC-02', 'label', ['jenis dokumen' => self::DEPENDENT_LABELS[$type]]),
                    'document' => $document,
                    'annex' => $type === 'KW' ? ($documents['LKW'] ?? null) : null,
                    'availability' => $create->jsonSerialize(),
                ];
            }
        }

        return [
            'id' => $invoice->id,
            'label' => $invoice->label(),
            'kind' => $invoice->kind,
            'layout' => $invoice->layout,
            'layout_label' => Invoice::LAYOUT_LABELS[$invoice->layout] ?? $invoice->layout,
            'status' => $invoice->status,
            'billing_label' => $invoice->billingLabel(),
            'billed_date' => $invoice->billed_date?->toDateString(),
            'due_date' => $invoice->due_date?->toDateString(),
            'termin_no' => $invoice->termin_no,
            'termin_percent' => $invoice->termin_percent === null ? null : InvoiceBuilder::percentText($invoice->termin_percent),
            'termin_amount' => $invoice->termin_amount,
            'tax_mode' => $invoice->tax_mode->value,
            'tax_mode_label' => $invoice->tax_mode->label(),
            'subtotal' => (int) $invoice->subtotal,
            'dpp' => $invoice->dpp === null ? null : (int) $invoice->dpp,
            'ppn' => (int) $invoice->ppn,
            'total' => $total,
            // JOGJA-GAP-007: the NSFP of the Faktur Pajak, asked of a final invoice with PPN.
            'tax_invoice_number' => $invoice->tax_invoice_number,
            'needs_tax_invoice' => $final && (int) $invoice->ppn > 0,
            'version' => $invoice->version,
            'bank' => $invoice->bankAccount ? self::bank($invoice->bankAccount) : null,
            'bank_account_id' => $invoice->bank_account_id,
            'delivery_ids' => $invoice->deliveries->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'deliveries' => $invoice->deliveries->map(fn (Delivery $d) => ['id' => $d->id, 'reference' => $d->reference(), 'send_date' => $d->send_date->toDateString()])->values()->all(),
            'payment_status' => $paymentStatus,
            'payment_label' => $paymentStatus === null ? null : (InvoiceBalances::STATUS_LABELS[$paymentStatus] ?? $paymentStatus),
            'cash_in' => $cash,
            'deductions' => $deductions,
            'write_off' => $writeOff,
            'settled' => $settled,
            'remaining' => $remaining,
            'overdue_days' => $overdue,
            'document' => $mainDocument,
            'dependents' => $dependents,
            'payments' => $payments,
            'availability' => [
                'A-INV-02' => Availability::for('A-INV-02', $can['manage'] && $invoice->status === 'draft'),
                'A-INV-03' => Availability::for('A-INV-03', $can['manage'] && $invoice->status === 'draft'),
                'A-INV-04' => Availability::for('A-INV-04', $can['manage'] && $final && ! $billed),
                'A-INV-05' => Availability::for('A-INV-05', $can['manage'] && $final && $billed, $activePayments === 0),
                'A-INV-07' => $final && (int) $invoice->ppn > 0 ? Availability::for('A-INV-07', $can['manage']) : Availability::hidden(),
                'A-PAY-01' => Availability::for('A-PAY-01', $can['manage'] && $final),
                'A-PAY-03' => ! $can['write_off'] || ! $final ? Availability::hidden()
                    : (! $billed ? Availability::disabled('A-PAY-03', __('billing.writeoff_not_billed'))
                        : ($remaining > 0 ? Availability::enabled() : Availability::disabled('A-PAY-03'))),
            ],
        ];
    }

    /**
     * One payment row: its figures, deductions and proof, its receipt (the Kuitansi Pembayaran: open draft, current final
     * or the last voided one, so a reversed payment keeps its *Batal* receipt in view) and the availability of A-PAY-02
     * and A-PAY-04.
     *
     * @param  array<string, mixed>|null  $receipt
     * @return array<string, mixed>
     */
    private static function payment(Payment $p, bool $manage, bool $canWriteOff, bool $open, ?array $receipt, ?Document $settledKuitansi): array
    {
        $deductions = $p->deductions->map(fn (PaymentDeduction $d) => [
            'id' => $d->id,
            'type' => $d->type,
            'label' => $d->label(),
            'amount' => (int) $d->amount,
            'reference' => $d->reference,
            'note' => $d->note,
        ])->values()->all();
        $writeOff = collect($deductions)->contains(fn (array $d) => $d['type'] === 'penghapusan');

        return [
            'id' => $p->id,
            'status' => $p->status,
            'received_date' => $p->received_date->toDateString(),
            'cash_amount' => (int) $p->cash_amount,
            'method' => $p->method,
            'method_label' => Payment::METHOD_LABELS[$p->method] ?? $p->method,
            'bank' => $p->bankAccount ? self::bank($p->bankAccount) : null,
            'reference' => $p->reference,
            'overpayment' => (bool) $p->overpayment_confirmed,
            'write_off' => $writeOff,
            'deductions' => $deductions,
            'settled' => $p->cash_amount + array_sum(array_column($deductions, 'amount')),
            'proof' => $p->proof instanceof Attachment ? AttachmentController::present($p->proof) : null,
            'void_reason' => $p->void_reason,
            'voided_at' => $p->voided_at?->toIso8601String(),
            'receipt' => $receipt,
            'availability' => [
                'A-PAY-02' => $writeOff && ! $canWriteOff ? Availability::hidden() : Availability::for('A-PAY-02', $manage && $p->status === 'active'),
                // A-PAY-04 shows only for an active payment without a live receipt; a write-off carries no cash at all.
                'A-PAY-04' => match (true) {
                    ! $manage || ! $open || $p->status !== 'active' || $writeOff || in_array($receipt['status'] ?? null, ['draft', 'final'], true) => Availability::hidden(),
                    (int) $p->cash_amount <= 0 => Availability::disabled('A-PAY-04'),
                    $settledKuitansi !== null => Availability::disabled('A-PAY-04', __('billing.receipt_settled_kuitansi', ['nomor' => $settledKuitansi->printedNumber()])),
                    default => Availability::enabled(),
                },
            ],
        ];
    }

    /** @return array{id: int, label: string, is_default: bool} */
    private static function bank(CompanyBankAccount $b): array
    {
        return ['id' => $b->id, 'label' => $b->bank_name.' ••• '.substr($b->account_number, -4), 'name' => $b->bank_name, 'number' => $b->account_number, 'holder' => $b->account_holder, 'is_default' => $b->is_default];
    }

    /**
     * The deliveries a per-delivery invoice may take (BR-60): received and not yet invoiced, with what they hold net of
     * posted returns. A delivery with nothing left to invoice is not offered.
     *
     * @return list<array<string, mixed>>
     */
    private static function eligibleDeliveries(Project $project): array
    {
        $claimed = BillingFigures::claimedDeliveries($project->id);
        $deliveries = Delivery::query()->where('project_id', $project->id)->where('status', 'received')->whereNotIn('id', $claimed)
            ->with('lines')->orderBy('send_date')->orderBy('id')->get();
        $items = ProjectItem::query()->where('project_id', $project->id)->get()->keyBy('id');
        $returned = DeliveryProgress::returned($deliveries->flatMap(fn (Delivery $d) => $d->lines->pluck('id'))->map(fn ($id) => (int) $id)->all());
        $notes = Document::query()->where('type', 'SJ')->where('source_type', 'delivery')->whereIn('source_id', $deliveries->pluck('id'))
            ->where('status', 'final')->pluck('number', 'source_id');

        return $deliveries->map(function (Delivery $d) use ($items, $returned, $notes) {
            $parts = [];
            foreach ($d->lines as $line) {
                $left = BigDecimal::of((string) $line->quantity)->minus($returned[(int) $line->id] ?? '0');
                if ($left->isPositive()) {
                    $parts[] = ($items->get($line->project_item_id)?->name ?? '').' × '.Quantity::format((string) $left->toScale(3));
                }
            }

            return [
                'id' => $d->id,
                'reference' => $d->kind === 'goods' ? (isset($notes[$d->id]) ? 'Surat Jalan '.$notes[$d->id] : 'Pengiriman '.$d->send_date->format('d-m-Y')) : 'Serah terima '.$d->send_date->format('d-m-Y'),
                'received_date' => $d->received_date?->toDateString(),
                'summary' => implode(', ', $parts),
                'billable' => $parts !== [],
            ];
        })->filter(fn (array $d) => $d['billable'])->values()->all();
    }

    /**
     * The documents of every invoice: the Invoice or Nota (`main`), its Kuitansi, Lampiran and SPP, each the open draft,
     * else the current final, else the last version.
     *
     * @param  Collection<int, Invoice>  $invoices
     * @return Collection<int, array<string, array<string, mixed>|null>>
     */
    private static function documents(Project $project, Collection $invoices): Collection
    {
        $all = Document::query()->where('project_id', $project->id)->whereIn('source_type', ['invoice', 'kuitansi'])->orderBy('id')->get();
        $invoiceOf = $all->where('source_type', 'invoice')->mapWithKeys(fn (Document $d) => [$d->id => (int) $d->source_id]);
        $out = [];
        foreach ($all->groupBy('lineage_id') as $versions) {
            $first = $versions->first();
            $invoiceId = $first->source_type === 'invoice' ? (int) $first->source_id : ($invoiceOf[$first->source_id] ?? null);
            if ($invoiceId === null) {
                continue;
            }
            $representative = $versions->firstWhere('status', 'draft') ?? $versions->firstWhere('status', 'final') ?? $versions->sortByDesc('revision')->first();
            if ($representative->status === 'void' && $versions->contains(fn (Document $d) => $d->status !== 'void')) {
                continue;
            }
            $key = in_array($first->type, ['INV', 'NOTA'], true) ? 'main' : $first->type;
            $current = $out[$invoiceId][$key] ?? null;
            // A voided Kuitansi or SPP gives way to a newer one of the same invoice.
            if ($current !== null && $current['status'] !== 'void' && $representative->status === 'void') {
                continue;
            }
            $out[$invoiceId][$key] = self::documentRow($representative, $versions->firstWhere('status', 'final'));
        }

        return collect($out);
    }

    /**
     * The receipt (Kuitansi Pembayaran) of every payment of the project: per payment the open draft or current final of
     * its live lineage, else its last voided one. A voided payment keeps its voided receipt in view (auditable).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function receipts(Project $project): Collection
    {
        $all = Document::query()->where('project_id', $project->id)->where('source_type', 'payment')->where('type', PaymentReceipts::TYPE)->orderBy('id')->get();
        $out = [];
        foreach ($all->groupBy('source_id') as $paymentId => $documents) {
            $lineages = $documents->groupBy('lineage_id')->map(fn (Collection $versions) => [
                'document' => $versions->firstWhere('status', 'draft') ?? $versions->firstWhere('status', 'final') ?? $versions->sortByDesc('revision')->first(),
                'final' => $versions->firstWhere('status', 'final'),
            ])->values();
            $pick = $lineages->first(fn (array $l) => $l['document']->status !== 'void') ?? $lineages->sortByDesc(fn (array $l) => $l['document']->id)->first();
            $out[(int) $paymentId] = self::documentRow($pick['document'], $pick['final']);
        }

        return collect($out);
    }

    /** @return array<string, mixed> */
    private static function documentRow(Document $document, ?Document $final): array
    {
        $draft = $document->status === 'draft';
        $ready = null;
        $missing = 0;
        if ($draft && $document->type !== 'LKW') {
            $builder = $document->type()->builder();
            $readiness = $builder->readiness($document, $builder->build($document));
            $ready = $readiness->ready();
            $missing = count($readiness->missing());
        }

        return [
            'id' => $document->id,
            'type' => $document->type,
            'label' => $document->type()->title,
            'status' => $document->status,
            'status_label' => Document::STATUS_LABELS[$document->status],
            'number' => $document->printedNumber(),
            'revision' => $document->revision,
            'href' => route('documents.show', $document, false),
            'download_url' => $draft ? null : route('documents.download', $document, false),
            'ready' => $ready,
            'missing_count' => $missing,
            'drift' => $document->status === 'final' && DriftDetector::drifted($document),
            'final_download_url' => $draft && $final !== null ? route('documents.download', $final, false) : null,
        ];
    }
}
