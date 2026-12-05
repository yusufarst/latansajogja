import { ChevronRight } from 'lucide-react';
import InputError from '@/components/input-error';
import { flagged, LOCKED_REASON } from '@/components/projects/item-grid/grid-table';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { sheetClass } from '@/components/users/sheet-class';
import { formatQuantity, formatRupiah } from '@/lib/format';
import type { EditPatch, GridRow, RowIssues } from '@/lib/item-grid';
import { rowAmount } from '@/lib/item-grid';
import { digitsOnly, groupDigits } from '@/lib/money-input';
import { toQuantity } from '@/lib/project-money';

/** The quantity line of a row: `2 unit × Rp 12.500.000`; what is not valid yet is left out, never guessed. */
function quantityLine(row: GridRow): string {
    const quantity = toQuantity(row.quantity);

    return [
        quantity === null ? row.quantity : formatQuantity(quantity, row.unit.trim() || undefined),
        row.unit_price === '' ? null : `× ${formatRupiah(Number(row.unit_price))}`,
    ]
        .filter(Boolean)
        .join(' ');
}

/** The item grid on phones (§8.5): a list, one row per item, a tap opens the edit sheet. */
export function ItemList({
    rows,
    errors,
    readOnly,
    onOpen,
}: {
    rows: GridRow[];
    errors: Record<string, RowIssues>;
    readOnly: boolean;
    onOpen: (key: string) => void;
}) {
    if (rows.length === 0) {
        return (
            <p className="py-2 text-sm text-muted-foreground" data-test="item-list-empty">
                Belum ada barang. Pindai kode atau ketik nama barang di atas.
            </p>
        );
    }

    return (
        <ul className="divide-y divide-border border-y border-border" data-test="item-list">
            {rows.map((row, index) => {
                const issues = Object.values(flagged(row, errors[row.key]));
                const amount = rowAmount(row);
                const body = (
                    <>
                        <span
                            className="w-8 shrink-0 text-right text-sm text-muted-foreground tabular-nums"
                            data-test="list-row-number"
                        >
                            {index + 1}.
                        </span>
                        <span className="grid min-w-0 flex-1 gap-0.5">
                            <span className="font-medium break-words">{row.name || 'Tanpa nama'}</span>
                            <span className="text-sm break-words text-muted-foreground">{quantityLine(row)}</span>
                            <span className="text-right text-sm font-medium tabular-nums">
                                {amount === null ? '—' : formatRupiah(amount)}
                            </span>
                            {issues.length > 0 && (
                                <span className="text-sm text-destructive" role="status">
                                    {issues.join(' ')}
                                </span>
                            )}
                        </span>
                        {!readOnly && (
                            <ChevronRight className="mt-1 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                        )}
                    </>
                );

                return (
                    <li key={row.key} id={`row-${row.key}`} className="scroll-mb-32" data-test="item-row">
                        {readOnly ? (
                            <div className="flex min-h-16 items-start gap-3 py-3">{body}</div>
                        ) : (
                            <button
                                type="button"
                                className="flex min-h-16 w-full items-start gap-3 rounded-md py-3 text-left outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                onClick={() => onOpen(row.key)}
                            >
                                {body}
                            </button>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}

/**
 * The edit sheet of one row (§8.5): Nama, Qty, Satuan, Harga satuan and Spesifikasi apply to the list at once; *Selesai*
 * closes it and *Hapus baris* removes the row with an undo toast. *Simpan ke katalog* is not offered yet.
 */
export function ItemSheet({
    row,
    index,
    errors,
    onEdit,
    onRemove,
    onClose,
}: {
    row: GridRow | null;
    index: number;
    errors: RowIssues | undefined;
    onEdit: (key: string, patch: EditPatch) => void;
    onRemove: (key: string) => void;
    onClose: () => void;
}) {
    const issues = row ? flagged(row, errors) : {};

    return (
        <Dialog
            open={row !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <DialogContent className={sheetClass} data-test="item-sheet">
                {row && (
                    <div className="grid gap-4">
                        <DialogHeader>
                            <DialogTitle>Baris {index + 1}</DialogTitle>
                            <DialogDescription>
                                Perubahan langsung masuk ke daftar. Simpan di bagian bawah halaman.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-2">
                            <Label htmlFor="sheet-name">Nama</Label>
                            <Input
                                id="sheet-name"
                                className="h-11"
                                value={row.name}
                                maxLength={500}
                                autoComplete="off"
                                aria-invalid={issues.name ? true : undefined}
                                onChange={(event) => onEdit(row.key, { name: event.target.value })}
                            />
                            <InputError message={issues.name} />
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div className="grid content-start gap-2">
                                <Label htmlFor="sheet-quantity">Qty</Label>
                                <Input
                                    id="sheet-quantity"
                                    className="h-11"
                                    inputMode="decimal"
                                    autoComplete="off"
                                    value={row.quantity}
                                    aria-invalid={issues.quantity ? true : undefined}
                                    onChange={(event) => onEdit(row.key, { quantity: event.target.value })}
                                />
                                <InputError message={issues.quantity} />
                            </div>
                            <div className="grid content-start gap-2">
                                <Label htmlFor="sheet-unit">Satuan</Label>
                                <Input
                                    id="sheet-unit"
                                    className="h-11"
                                    maxLength={32}
                                    autoComplete="off"
                                    value={row.unit}
                                    aria-invalid={issues.unit ? true : undefined}
                                    onChange={(event) => onEdit(row.key, { unit: event.target.value })}
                                />
                                <InputError message={issues.unit} />
                            </div>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="sheet-price">Harga satuan</Label>
                            <Input
                                id="sheet-price"
                                className="h-11"
                                inputMode="numeric"
                                autoComplete="off"
                                placeholder="0"
                                value={groupDigits(row.unit_price)}
                                aria-invalid={issues.unit_price ? true : undefined}
                                onChange={(event) => onEdit(row.key, { unit_price: digitsOnly(event.target.value) })}
                            />
                            <InputError message={issues.unit_price} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="sheet-spec">Spesifikasi</Label>
                            <Textarea
                                id="sheet-spec"
                                rows={3}
                                maxLength={5000}
                                value={row.specification}
                                onChange={(event) => onEdit(row.key, { specification: event.target.value })}
                            />
                        </div>
                        {row.delivered && (
                            <p className="text-sm text-muted-foreground">
                                Sudah dikirim {formatQuantity(row.delivered, row.unit)}; jumlah tidak bisa di bawahnya.
                            </p>
                        )}
                        <DialogFooter className="gap-2">
                            <div className="grid gap-1">
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="min-h-11"
                                    disabled={row.locked}
                                    data-test="sheet-delete"
                                    onClick={() => onRemove(row.key)}
                                >
                                    Hapus baris
                                </Button>
                                {row.locked && <p className="text-sm text-muted-foreground">{LOCKED_REASON}</p>}
                            </div>
                            <Button type="button" className="min-h-11" data-test="sheet-done" onClick={onClose}>
                                Selesai
                            </Button>
                        </DialogFooter>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
