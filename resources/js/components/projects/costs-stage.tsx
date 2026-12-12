import { Link, router } from '@inertiajs/react';
import { ChevronRight, Paperclip, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/companies/confirm-dialog';
import { OtherCostDialog } from '@/components/projects/other-cost-dialog';
import { PurchaseStatusBadge } from '@/components/purchases/badges';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useMediaQuery } from '@/hooks/use-media-query';
import { actions } from '@/lib/actions';
import { plainRupiah } from '@/lib/billing';
import { fillCopy } from '@/lib/copy';
import { formatDateCompact, formatRupiah } from '@/lib/format';
import type { CostsView, OtherCost } from '@/types/purchase';

/** A figure of the summary: label (with an optional small note) on the left, the amount on the right. */
function Figure({
    label,
    note,
    value,
    test,
    strong = false,
}: {
    label: string;
    note?: string;
    value: number;
    test: string;
    strong?: boolean;
}) {
    return (
        <div className="flex items-baseline justify-between gap-4">
            <dt className={strong ? 'font-medium' : 'text-muted-foreground'}>
                {label}
                {note && <span className="block text-xs font-normal text-muted-foreground">{note}</span>}
            </dt>
            <dd className={strong ? 'text-base font-semibold tabular-nums' : 'tabular-nums'} data-test={test}>
                {formatRupiah(value)}
            </dd>
        </div>
    );
}

/**
 * S-29 Biaya & Pembelian: the project cost and the money that went out (purchase prices and costs, so only with
 * `purchases.manage`), the purchases of the project with *Catat pembelian* and its prefill (A-PUR-01), and the other
 * costs with *Catat biaya lain* (A-PUR-08) and *Hapus biaya* (A-PUR-09). Supplier payments are made on the purchase.
 */
export function CostsStage({ label, projectId, costs }: { label: string; projectId: number; costs: CostsView }) {
    const table = useMediaQuery('(min-width: 1024px)');
    const { summary } = costs;
    const addCost = costs.availability['A-PUR-08'];
    const removeCost = costs.availability['A-PUR-09'];
    const [recording, setRecording] = useState(false);
    const [removing, setRemoving] = useState<OtherCost | null>(null);
    const [busy, setBusy] = useState(false);
    const [failure, setFailure] = useState<string | undefined>(undefined);

    const confirmRemove = () => {
        if (!removing || busy) {
            return;
        }
        router.delete(`/project-costs/${removing.id}`, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: (page) => {
                if (page.flash?.toast?.type !== 'error') {
                    setRemoving(null);
                }
            },
            onError: (serverErrors) => setFailure(Object.values(serverErrors)[0]),
        });
    };

    const create = costs.create_href && (
        <Button asChild className="min-h-11 md:min-h-9">
            <Link href={costs.create_href} data-test="add-purchase" data-action="A-PUR-01">
                <Plus aria-hidden="true" />
                {actions['A-PUR-01'].label}
            </Link>
        </Button>
    );

    return (
        <div className="grid gap-4" data-test="costs-stage">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-lg font-semibold">{label}</h2>
                {costs.purchases.length > 0 && create}
            </div>

            <div className="grid gap-4 lg:grid-cols-2" data-test="costs-summary">
                <section aria-label="Biaya proyek" className="grid content-start gap-2 text-sm">
                    <dl className="grid gap-2">
                        <Figure label="Biaya proyek" value={summary.cost_total} test="costs-cost-total" strong />
                        <div className="grid gap-2 border-l border-border pl-3">
                            <Figure
                                label="Stok keluar ke proyek"
                                value={summary.stock_issued_total}
                                test="costs-stock-issued-total"
                            />
                            <Figure
                                label="Pembelian langsung ke proyek"
                                note="tanpa PPN"
                                value={summary.direct_lines_total}
                                test="costs-direct-total"
                            />
                            <Figure label="Biaya lain" value={summary.other_costs_total} test="costs-other-total" />
                            <Figure
                                label="Potongan biaya (fee, biaya bank, pembulatan)"
                                value={summary.fees_total}
                                test="costs-fees-total"
                            />
                        </div>
                    </dl>
                    {summary.cost_incomplete && (
                        <p className="text-xs text-muted-foreground" data-test="costs-incomplete">
                            Sebagian nilai stok belum diketahui; biaya bisa lebih besar.
                        </p>
                    )}
                </section>
                <section aria-label="Uang keluar" className="grid content-start gap-2 text-sm">
                    <dl className="grid gap-2">
                        <Figure label="Uang keluar" value={summary.money_out_total} test="costs-money-out" strong />
                        <div className="grid gap-2 border-l border-border pl-3">
                            <Figure
                                label="Dibayar ke supplier"
                                value={summary.supplier_paid_total}
                                test="costs-supplier-paid-total"
                            />
                            <Figure label="Biaya lain" value={summary.other_costs_total} test="costs-money-out-other" />
                        </div>
                        <div className="border-t border-border pt-2">
                            <Figure
                                label="Total pembelian"
                                value={summary.purchases_total}
                                test="costs-purchases-total"
                            />
                        </div>
                    </dl>
                </section>
            </div>

            {costs.purchases.length === 0 ? (
                <div className="grid justify-items-start gap-3 py-2" data-test="costs-empty">
                    <p className="text-sm text-muted-foreground">Belum ada pembelian untuk proyek ini.</p>
                    {create}
                </div>
            ) : table ? (
                <Table data-test="costs-purchases">
                    <TableHeader>
                        <TableRow className="hover:bg-transparent">
                            <TableHead className="w-12 text-right">No.</TableHead>
                            <TableHead>Tanggal</TableHead>
                            <TableHead>Supplier</TableHead>
                            <TableHead className="text-right">Baris</TableHead>
                            <TableHead className="text-right">Total</TableHead>
                            <TableHead>PO</TableHead>
                            <TableHead>Status</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {costs.purchases.map((purchase, index) => (
                            <TableRow key={purchase.id} data-test={`cost-purchase-${purchase.id}`}>
                                <TableCell className="text-right align-top text-muted-foreground tabular-nums">
                                    {index + 1}
                                </TableCell>
                                <TableCell className="align-top whitespace-nowrap tabular-nums">
                                    {formatDateCompact(purchase.order_date)}
                                </TableCell>
                                <TableCell className="max-w-56 align-top whitespace-normal">
                                    <Link
                                        href={purchase.href}
                                        className="font-medium break-words underline-offset-4 hover:underline focus-visible:underline"
                                    >
                                        {purchase.supplier.name}
                                    </Link>
                                </TableCell>
                                <TableCell className="text-right align-top tabular-nums">
                                    {purchase.line_count}
                                </TableCell>
                                <TableCell className="text-right align-top whitespace-nowrap tabular-nums">
                                    {formatRupiah(purchase.total)}
                                </TableCell>
                                <TableCell className="align-top break-all whitespace-normal">
                                    {purchase.po_number ?? '—'}
                                </TableCell>
                                <TableCell className="align-top">
                                    <PurchaseStatusBadge status={purchase.status} label={purchase.status_label} />
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            ) : (
                <ul className="divide-y divide-border border-y border-border" data-test="costs-purchases">
                    {costs.purchases.map((purchase, index) => (
                        <li key={purchase.id}>
                            <Link
                                href={purchase.href}
                                data-test={`cost-purchase-${purchase.id}`}
                                className="flex min-h-16 items-start gap-3 rounded-md py-3 outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            >
                                <span className="w-8 shrink-0 pt-0.5 text-right text-sm text-muted-foreground tabular-nums">
                                    {index + 1}.
                                </span>
                                <span className="grid min-w-0 flex-1 gap-1">
                                    <span className="flex items-start justify-between gap-3">
                                        <span className="min-w-0 font-medium break-words">
                                            {purchase.supplier.name}
                                        </span>
                                        <span className="shrink-0 text-sm whitespace-nowrap tabular-nums">
                                            {formatRupiah(purchase.total)}
                                        </span>
                                    </span>
                                    <span className="text-sm break-words text-muted-foreground">
                                        {formatDateCompact(purchase.order_date)} · {purchase.line_count} baris
                                        {purchase.po_number ? ` · ${purchase.po_number}` : ''}
                                    </span>
                                    <span>
                                        <PurchaseStatusBadge status={purchase.status} label={purchase.status_label} />
                                    </span>
                                </span>
                                <ChevronRight
                                    className="mt-1 size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}

            <section aria-labelledby="other-costs-heading" className="grid gap-3" data-test="other-costs">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h3 id="other-costs-heading" className="text-base font-semibold">
                        Biaya lain
                    </h3>
                    {addCost.visible && (
                        <Button
                            type="button"
                            className="min-h-11 md:min-h-9"
                            disabled={!addCost.enabled}
                            data-action="A-PUR-08"
                            data-test="add-other-cost"
                            onClick={() => setRecording(true)}
                        >
                            <Plus aria-hidden="true" />
                            {actions['A-PUR-08'].label}
                        </Button>
                    )}
                </div>
                {costs.other_costs.length === 0 ? (
                    <p className="text-sm text-muted-foreground" data-test="other-costs-empty">
                        Belum ada biaya lain untuk proyek ini.
                    </p>
                ) : table ? (
                    <Table data-test="other-costs-list">
                        <TableHeader>
                            <TableRow className="hover:bg-transparent">
                                <TableHead>Tanggal</TableHead>
                                <TableHead>Kategori</TableHead>
                                <TableHead>Keterangan</TableHead>
                                <TableHead className="text-right">Jumlah</TableHead>
                                <TableHead>Bukti</TableHead>
                                {removeCost.visible && <TableHead className="w-12" />}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {costs.other_costs.map((cost) => (
                                <TableRow key={cost.id} data-test={`other-cost-${cost.id}`}>
                                    <TableCell className="align-top whitespace-nowrap tabular-nums">
                                        {formatDateCompact(cost.cost_date)}
                                    </TableCell>
                                    <TableCell className="align-top">{cost.category_label}</TableCell>
                                    <TableCell className="max-w-72 align-top break-words whitespace-normal">
                                        {cost.description}
                                    </TableCell>
                                    <TableCell className="text-right align-top whitespace-nowrap tabular-nums">
                                        {formatRupiah(cost.amount)}
                                    </TableCell>
                                    <TableCell className="max-w-48 align-top whitespace-normal">
                                        <ProofLink proof={cost.proof} />
                                    </TableCell>
                                    {removeCost.visible && (
                                        <TableCell className="align-top">
                                            <RemoveCostButton
                                                cost={cost}
                                                enabled={removeCost.enabled}
                                                onRemove={() => {
                                                    setFailure(undefined);
                                                    setRemoving(cost);
                                                }}
                                            />
                                        </TableCell>
                                    )}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                ) : (
                    <ul className="divide-y divide-border border-y border-border" data-test="other-costs-list">
                        {costs.other_costs.map((cost) => (
                            <li
                                key={cost.id}
                                className="flex items-start gap-2 py-3"
                                data-test={`other-cost-${cost.id}`}
                            >
                                <span className="grid min-w-0 flex-1 gap-1">
                                    <span className="flex items-start justify-between gap-3">
                                        <span className="min-w-0 font-medium break-words">{cost.description}</span>
                                        <span className="shrink-0 text-sm whitespace-nowrap tabular-nums">
                                            {formatRupiah(cost.amount)}
                                        </span>
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {formatDateCompact(cost.cost_date)} · {cost.category_label}
                                    </span>
                                    <ProofLink proof={cost.proof} />
                                </span>
                                {removeCost.visible && (
                                    <RemoveCostButton
                                        cost={cost}
                                        enabled={removeCost.enabled}
                                        onRemove={() => {
                                            setFailure(undefined);
                                            setRemoving(cost);
                                        }}
                                    />
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            {recording && (
                <OtherCostDialog
                    projectId={projectId}
                    categories={costs.categories}
                    onClose={() => setRecording(false)}
                />
            )}
            <ConfirmDialog
                action="A-PUR-09"
                open={removing !== null}
                busy={busy}
                destructive
                error={failure}
                text={
                    removing
                        ? fillCopy(actions['A-PUR-09'].confirmation.text, {
                              deskripsi: removing.description,
                              jumlah: plainRupiah(removing.amount),
                          })
                        : ''
                }
                onCancel={() => !busy && setRemoving(null)}
                onConfirm={confirmRemove}
            />
        </div>
    );
}

function ProofLink({ proof }: { proof: OtherCost['proof'] }) {
    if (!proof) {
        return null;
    }

    return (
        <a
            href={proof.href}
            target="_blank"
            rel="noreferrer"
            className="inline-flex min-h-11 w-fit items-center gap-1 text-sm break-all underline-offset-4 hover:underline focus-visible:underline md:min-h-0"
            data-test="other-cost-proof"
        >
            <Paperclip className="size-4 shrink-0" aria-hidden="true" />
            {proof.name}
        </a>
    );
}

function RemoveCostButton({ cost, enabled, onRemove }: { cost: OtherCost; enabled: boolean; onRemove: () => void }) {
    return (
        <Button
            type="button"
            variant="outline"
            size="icon"
            className="size-11 text-destructive-strong md:size-9"
            disabled={!enabled}
            aria-label={`${actions['A-PUR-09'].label}: ${cost.description}`}
            data-action="A-PUR-09"
            data-test={`delete-other-cost-${cost.id}`}
            onClick={onRemove}
        >
            <Trash2 aria-hidden="true" />
        </Button>
    );
}
