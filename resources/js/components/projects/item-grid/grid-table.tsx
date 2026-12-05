import { EllipsisVertical } from 'lucide-react';
import type { KeyboardEvent, ReactNode } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { formatQuantity, formatRupiah } from '@/lib/format';
import type { CellField, EditPatch, GridRow, RowIssues } from '@/lib/item-grid';
import { rowAmount } from '@/lib/item-grid';
import { digitsOnly, groupDigits } from '@/lib/money-input';
import { cn } from '@/lib/utils';

export const LOCKED_REASON = 'Baris ini sudah dikirim atau ditagih, jadi tidak bisa dihapus.';

export const cellId = (key: string, field: CellField | 'specification') => `cell-${key}-${field}`;
export const rowDomId = (key: string) => `row-${key}`;

/** Empty unit or price is flagged at once (the line was added without them); every other cell after a save attempt. */
export function flagged(row: GridRow, errors: RowIssues | undefined): RowIssues {
    const live: RowIssues = {};
    if (row.name.trim() !== '' && row.unit.trim() === '') {
        live.unit = 'Isi satuan.';
    }
    if (row.name.trim() !== '' && row.unit_price === '') {
        live.unit_price = 'Isi harga satuan.';
    }

    return { ...live, ...errors };
}

const cellInput = 'h-9 shadow-none';

/**
 * The grid of S-23 from 768 px (§8.5): No., Barang / Jasa with its Spesifikasi, Qty, Satuan, Harga satuan, Jumlah and the
 * row menu. Tab and Shift+Tab move across cells, Enter moves down and, on the last row, starts a new row. The last row
 * of the table is the add row (the screen's scan field).
 */
export function GridTable({
    rows,
    errors,
    readOnly,
    addRow,
    onEdit,
    onRemove,
    onEnter,
}: {
    rows: GridRow[];
    errors: Record<string, RowIssues>;
    readOnly: boolean;
    addRow: ReactNode;
    onEdit: (key: string, patch: EditPatch) => void;
    onRemove: (key: string) => void;
    onEnter: (key: string, field: CellField) => void;
}) {
    const [open, setOpen] = useState<Set<string>>(
        () => new Set(rows.filter((r) => r.specification !== '').map((r) => r.key)),
    );

    const enter = (key: string, field: CellField) => (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'Enter' && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            onEnter(key, field);
        }
    };

    return (
        <Table data-test="item-grid">
            <caption className="sr-only">Barang dan harga proyek</caption>
            <TableHeader>
                <TableRow className="hover:bg-transparent">
                    <TableHead className="w-10 text-right">No.</TableHead>
                    <TableHead>Barang / Jasa</TableHead>
                    <TableHead className="w-20 text-right">Qty</TableHead>
                    <TableHead className="w-24">Satuan</TableHead>
                    <TableHead className="w-32 text-right">Harga satuan</TableHead>
                    <TableHead className="w-32 text-right">Jumlah</TableHead>
                    <TableHead className="w-11">
                        <span className="sr-only">Aksi</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.map((row, index) => {
                    const n = index + 1;
                    const issues = flagged(row, errors[row.key]);
                    const amount = rowAmount(row);
                    const expanded = open.has(row.key);

                    return (
                        <TableRow
                            key={row.key}
                            id={rowDomId(row.key)}
                            data-test="item-row"
                            className="scroll-mb-32 hover:bg-transparent"
                        >
                            <TableCell
                                className="pt-3.5 text-right align-top text-muted-foreground tabular-nums"
                                data-test="list-row-number"
                            >
                                {n}
                            </TableCell>
                            <TableCell className="align-top whitespace-normal">
                                {readOnly ? (
                                    <div className="grid gap-0.5 py-1.5">
                                        <span className="font-medium break-words">{row.name}</span>
                                        {row.product_code && (
                                            <span className="font-mono text-xs text-muted-foreground">
                                                {row.product_code}
                                            </span>
                                        )}
                                        {row.specification && (
                                            <span className="text-sm break-words whitespace-pre-line text-muted-foreground">
                                                {row.specification}
                                            </span>
                                        )}
                                    </div>
                                ) : (
                                    <div className="grid gap-1">
                                        <Input
                                            id={cellId(row.key, 'name')}
                                            aria-label={`Nama barang atau jasa baris ${n}`}
                                            aria-invalid={issues.name ? true : undefined}
                                            aria-describedby={
                                                issues.name ? `${cellId(row.key, 'name')}-error` : undefined
                                            }
                                            className={cellInput}
                                            value={row.name}
                                            maxLength={500}
                                            autoComplete="off"
                                            onChange={(event) => onEdit(row.key, { name: event.target.value })}
                                            onKeyDown={enter(row.key, 'name')}
                                        />
                                        <InputError
                                            id={`${cellId(row.key, 'name')}-error`}
                                            message={issues.name}
                                            className="text-xs"
                                        />
                                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                            <button
                                                type="button"
                                                aria-expanded={expanded}
                                                aria-controls={cellId(row.key, 'specification')}
                                                className="-ml-1 inline-flex min-h-6 items-center rounded px-1 text-xs text-muted-foreground underline-offset-4 outline-none hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                                onClick={() =>
                                                    setOpen((current) => {
                                                        const next = new Set(current);
                                                        if (!next.delete(row.key)) {
                                                            next.add(row.key);
                                                        }

                                                        return next;
                                                    })
                                                }
                                            >
                                                <span aria-hidden="true">{expanded ? '▾' : '▸'}&nbsp;</span>
                                                Spesifikasi
                                            </button>
                                            {row.product_code && (
                                                <span className="font-mono text-xs text-muted-foreground">
                                                    {row.product_code}
                                                </span>
                                            )}
                                        </div>
                                        {expanded && (
                                            <Textarea
                                                id={cellId(row.key, 'specification')}
                                                aria-label={`Spesifikasi baris ${n}`}
                                                className="min-h-16 shadow-none"
                                                rows={2}
                                                maxLength={5000}
                                                value={row.specification}
                                                onChange={(event) =>
                                                    onEdit(row.key, { specification: event.target.value })
                                                }
                                            />
                                        )}
                                    </div>
                                )}
                                {row.delivered && (
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        Sudah dikirim {formatQuantity(row.delivered, row.unit)}; jumlah tidak bisa di
                                        bawahnya.
                                    </p>
                                )}
                            </TableCell>
                            <TableCell className="align-top whitespace-normal">
                                {readOnly ? (
                                    <span className="block py-1.5 text-right tabular-nums">{row.quantity}</span>
                                ) : (
                                    <>
                                        <Input
                                            id={cellId(row.key, 'quantity')}
                                            aria-label={`Qty baris ${n}`}
                                            aria-invalid={issues.quantity ? true : undefined}
                                            aria-describedby={
                                                issues.quantity ? `${cellId(row.key, 'quantity')}-error` : undefined
                                            }
                                            className={cn(cellInput, 'text-right tabular-nums')}
                                            inputMode="decimal"
                                            autoComplete="off"
                                            value={row.quantity}
                                            onChange={(event) => onEdit(row.key, { quantity: event.target.value })}
                                            onKeyDown={enter(row.key, 'quantity')}
                                        />
                                        <InputError
                                            id={`${cellId(row.key, 'quantity')}-error`}
                                            message={issues.quantity}
                                            className="mt-1 text-xs"
                                        />
                                    </>
                                )}
                            </TableCell>
                            <TableCell className="align-top whitespace-normal">
                                {readOnly ? (
                                    <span className="block py-1.5">{row.unit}</span>
                                ) : (
                                    <>
                                        <Input
                                            id={cellId(row.key, 'unit')}
                                            aria-label={`Satuan baris ${n}`}
                                            aria-invalid={issues.unit ? true : undefined}
                                            aria-describedby={
                                                issues.unit ? `${cellId(row.key, 'unit')}-error` : undefined
                                            }
                                            className={cellInput}
                                            value={row.unit}
                                            maxLength={32}
                                            autoComplete="off"
                                            onChange={(event) => onEdit(row.key, { unit: event.target.value })}
                                            onKeyDown={enter(row.key, 'unit')}
                                        />
                                        <InputError
                                            id={`${cellId(row.key, 'unit')}-error`}
                                            message={issues.unit}
                                            className="mt-1 text-xs"
                                        />
                                    </>
                                )}
                            </TableCell>
                            <TableCell className="align-top whitespace-normal">
                                {readOnly ? (
                                    <span className="block py-1.5 text-right tabular-nums">
                                        {groupDigits(row.unit_price)}
                                    </span>
                                ) : (
                                    <>
                                        <Input
                                            id={cellId(row.key, 'unit_price')}
                                            aria-label={`Harga satuan baris ${n}`}
                                            aria-invalid={issues.unit_price ? true : undefined}
                                            aria-describedby={
                                                issues.unit_price ? `${cellId(row.key, 'unit_price')}-error` : undefined
                                            }
                                            className={cn(cellInput, 'text-right tabular-nums')}
                                            inputMode="numeric"
                                            autoComplete="off"
                                            placeholder="0"
                                            value={groupDigits(row.unit_price)}
                                            onChange={(event) =>
                                                onEdit(row.key, { unit_price: digitsOnly(event.target.value) })
                                            }
                                            onKeyDown={enter(row.key, 'unit_price')}
                                        />
                                        <InputError
                                            id={`${cellId(row.key, 'unit_price')}-error`}
                                            message={issues.unit_price}
                                            className="mt-1 text-xs"
                                        />
                                    </>
                                )}
                            </TableCell>
                            <TableCell
                                className="pt-3.5 text-right align-top whitespace-nowrap tabular-nums"
                                data-test="row-amount"
                            >
                                {amount === null ? '—' : formatRupiah(amount)}
                            </TableCell>
                            <TableCell className="align-top">
                                {!readOnly && (
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Menu baris ${n}`}
                                                data-test="row-menu"
                                            >
                                                <EllipsisVertical aria-hidden="true" />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end" className="w-64 max-w-[calc(100vw-2rem)]">
                                            <DropdownMenuItem
                                                disabled={row.locked}
                                                data-test="row-delete"
                                                onSelect={() => onRemove(row.key)}
                                                className="items-start py-2"
                                            >
                                                <span className="grid gap-0.5">
                                                    <span>Hapus baris</span>
                                                    {row.locked && (
                                                        <span className="text-xs whitespace-normal text-muted-foreground">
                                                            {LOCKED_REASON}
                                                        </span>
                                                    )}
                                                </span>
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                )}
                            </TableCell>
                        </TableRow>
                    );
                })}
                {!readOnly && (
                    <TableRow className="hover:bg-transparent" data-test="item-add-row">
                        <TableCell className="pt-3.5 text-right align-top text-muted-foreground" aria-hidden="true">
                            +
                        </TableCell>
                        <TableCell colSpan={6} className="align-top whitespace-normal">
                            {addRow}
                        </TableCell>
                    </TableRow>
                )}
            </TableBody>
        </Table>
    );
}
