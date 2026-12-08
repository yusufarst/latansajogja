import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { formatQuantity, formatRupiah } from '@/lib/format';
import { digitsOnly, groupDigits } from '@/lib/money-input';
import { amountOf, canEnterStock } from '@/lib/purchase';
import type { LineField, LineIssues, PurchaseLine } from '@/lib/purchase';
import { toQuantity } from '@/lib/project-money';
import { lastPriceHint } from '@/components/purchases/product-search';
import type { PurchaseItemOption } from '@/types/purchase';

export type LinePatch = Partial<
    Pick<PurchaseLine, 'name' | 'specification' | 'quantity' | 'unit' | 'unit_price' | 'into_stock' | 'project_item_id'>
>;

export const lineFieldId = (key: string, field: LineField | 'specification') => `line-${key}-${field}`;
const NONE = '__none__';

/** Why *Masuk stok* is off and disabled: a free-text line or a product whose stock is not tracked (BR-80). */
const stockReason = (line: PurchaseLine): string =>
    line.product_id === null ? 'Hanya untuk barang katalog yang dilacak stoknya.' : 'Barang ini tidak dilacak stoknya.';

/** The quantity line of a read-only row: `2 rim × Rp 58.000`. */
function quantityLine(line: PurchaseLine): string {
    const quantity = toQuantity(line.quantity);

    return [
        quantity === null ? line.quantity : formatQuantity(quantity, line.unit.trim() || undefined),
        line.unit_price === '' ? null : `× ${formatRupiah(Number(line.unit_price))}`,
    ]
        .filter(Boolean)
        .join(' ');
}

/**
 * The lines of S-42 (§8.16): one block per line, the same on phones and desktops. Name with its Spesifikasi, Qty,
 * Satuan, Harga satuan, Jumlah, *Masuk stok*, the optional *Barang proyek* link and the remove button. The amount is
 * quantity × price rounded half up (BR-14).
 */
export function LineEditor({
    lines,
    errors,
    readOnly,
    items,
    onEdit,
    onRemove,
}: {
    lines: PurchaseLine[];
    errors: Record<string, LineIssues>;
    readOnly: boolean;
    /** The items of the chosen project a line may link to; empty without a project. */
    items: PurchaseItemOption[];
    onEdit: (key: string, patch: LinePatch) => void;
    onRemove: (key: string) => void;
}) {
    const [open, setOpen] = useState<Set<string>>(
        () => new Set(lines.filter((line) => line.specification !== '').map((line) => line.key)),
    );

    if (lines.length === 0) {
        return (
            <p className="py-2 text-sm text-muted-foreground" data-test="purchase-lines-empty">
                {readOnly ? 'Belum ada barang.' : 'Belum ada barang. Cari barang di atas atau tambah baris.'}
            </p>
        );
    }

    return (
        <ol className="divide-y divide-border border-y border-border" data-test="purchase-lines" aria-label="Barang">
            {lines.map((line, index) => {
                const n = index + 1;
                const issues = errors[line.key] ?? {};
                const amount = amountOf(line);
                const enterable = canEnterStock(line);
                const expanded = open.has(line.key);
                const itemName = items.find((item) => item.id === line.project_item_id)?.name;

                if (readOnly) {
                    return (
                        <li
                            key={line.key}
                            id={`row-${line.key}`}
                            className="flex items-start gap-3 py-3"
                            data-test="purchase-line"
                        >
                            <span
                                className="w-8 shrink-0 text-right text-sm text-muted-foreground tabular-nums"
                                data-test="list-row-number"
                            >
                                {n}.
                            </span>
                            <span className="grid min-w-0 flex-1 gap-0.5">
                                <span className="font-medium break-words">{line.name}</span>
                                {line.product_code && (
                                    <span className="font-mono text-xs text-muted-foreground">{line.product_code}</span>
                                )}
                                {line.specification && (
                                    <span className="text-sm break-words whitespace-pre-line text-muted-foreground">
                                        {line.specification}
                                    </span>
                                )}
                                <span className="text-sm break-words text-muted-foreground">{quantityLine(line)}</span>
                                <span className="flex flex-wrap gap-x-3 text-sm text-muted-foreground">
                                    <span>{line.into_stock ? 'Masuk stok' : 'Langsung ke proyek atau pemakaian'}</span>
                                    {itemName && <span>Barang proyek: {itemName}</span>}
                                </span>
                                {line.into_stock && line.received !== undefined && Number(line.received) > 0 && (
                                    <span className="text-sm text-muted-foreground" data-test="line-received">
                                        Diterima {formatQuantity(line.received)} dari {line.quantity}
                                        {line.unit ? ` ${line.unit}` : ''}
                                    </span>
                                )}
                            </span>
                            <span className="shrink-0 text-sm font-medium tabular-nums" data-test="row-amount">
                                {amount === null ? '—' : formatRupiah(amount)}
                            </span>
                        </li>
                    );
                }

                return (
                    <li
                        key={line.key}
                        id={`row-${line.key}`}
                        className="grid scroll-mb-32 gap-3 py-4"
                        data-test="purchase-line"
                    >
                        <div className="flex items-start gap-3">
                            <span
                                className="w-8 shrink-0 pt-3 text-right text-sm text-muted-foreground tabular-nums md:pt-2"
                                data-test="list-row-number"
                            >
                                {n}.
                            </span>
                            <div className="grid min-w-0 flex-1 gap-1">
                                <Label
                                    htmlFor={lineFieldId(line.key, 'name')}
                                    className="text-xs text-muted-foreground"
                                >
                                    Barang
                                </Label>
                                <Input
                                    id={lineFieldId(line.key, 'name')}
                                    aria-label={`Barang baris ${n}`}
                                    aria-invalid={issues.name ? true : undefined}
                                    aria-describedby={
                                        issues.name ? `${lineFieldId(line.key, 'name')}-error` : undefined
                                    }
                                    className="h-11 shadow-none md:h-9"
                                    value={line.name}
                                    maxLength={500}
                                    autoComplete="off"
                                    onChange={(event) => onEdit(line.key, { name: event.target.value })}
                                />
                                <InputError id={`${lineFieldId(line.key, 'name')}-error`} message={issues.name} />
                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <button
                                        type="button"
                                        aria-expanded={expanded}
                                        aria-controls={lineFieldId(line.key, 'specification')}
                                        className="-ml-1 inline-flex min-h-6 items-center rounded px-1 text-xs text-muted-foreground underline-offset-4 outline-none hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                        onClick={() =>
                                            setOpen((current) => {
                                                const next = new Set(current);
                                                if (!next.delete(line.key)) {
                                                    next.add(line.key);
                                                }

                                                return next;
                                            })
                                        }
                                    >
                                        <span aria-hidden="true">{expanded ? '▾' : '▸'}&nbsp;</span>
                                        Spesifikasi
                                    </button>
                                    {line.product_code && (
                                        <span className="font-mono text-xs text-muted-foreground">
                                            {line.product_code}
                                        </span>
                                    )}
                                </div>
                                {expanded && (
                                    <Textarea
                                        id={lineFieldId(line.key, 'specification')}
                                        aria-label={`Spesifikasi baris ${n}`}
                                        className="min-h-16 shadow-none"
                                        rows={2}
                                        maxLength={5000}
                                        value={line.specification}
                                        onChange={(event) => onEdit(line.key, { specification: event.target.value })}
                                    />
                                )}
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="mt-5 size-11 shrink-0 md:size-9"
                                aria-label={`Hapus baris ${n}`}
                                data-test="row-delete"
                                onClick={() => onRemove(line.key)}
                            >
                                <Trash2 aria-hidden="true" />
                            </Button>
                        </div>

                        <div className="grid grid-cols-2 gap-3 pl-11 md:grid-cols-[6rem_7rem_minmax(8rem,1fr)_auto]">
                            <div className="grid content-start gap-1">
                                <Label
                                    htmlFor={lineFieldId(line.key, 'quantity')}
                                    className="text-xs text-muted-foreground"
                                >
                                    Qty
                                </Label>
                                <Input
                                    id={lineFieldId(line.key, 'quantity')}
                                    aria-label={`Qty baris ${n}`}
                                    aria-invalid={issues.quantity ? true : undefined}
                                    aria-describedby={
                                        issues.quantity ? `${lineFieldId(line.key, 'quantity')}-error` : undefined
                                    }
                                    className="h-11 text-right tabular-nums shadow-none md:h-9"
                                    inputMode="decimal"
                                    autoComplete="off"
                                    value={line.quantity}
                                    onChange={(event) => onEdit(line.key, { quantity: event.target.value })}
                                />
                                <InputError
                                    id={`${lineFieldId(line.key, 'quantity')}-error`}
                                    message={issues.quantity}
                                />
                            </div>
                            <div className="grid content-start gap-1">
                                <Label
                                    htmlFor={lineFieldId(line.key, 'unit')}
                                    className="text-xs text-muted-foreground"
                                >
                                    Satuan
                                </Label>
                                <Input
                                    id={lineFieldId(line.key, 'unit')}
                                    aria-label={`Satuan baris ${n}`}
                                    aria-invalid={issues.unit ? true : undefined}
                                    aria-describedby={
                                        issues.unit ? `${lineFieldId(line.key, 'unit')}-error` : undefined
                                    }
                                    className="h-11 shadow-none md:h-9"
                                    maxLength={32}
                                    autoComplete="off"
                                    value={line.unit}
                                    onChange={(event) => onEdit(line.key, { unit: event.target.value })}
                                />
                                <InputError id={`${lineFieldId(line.key, 'unit')}-error`} message={issues.unit} />
                            </div>
                            <div className="col-span-2 grid content-start gap-1 md:col-span-1">
                                <Label
                                    htmlFor={lineFieldId(line.key, 'unit_price')}
                                    className="text-xs text-muted-foreground"
                                >
                                    Harga satuan
                                </Label>
                                <Input
                                    id={lineFieldId(line.key, 'unit_price')}
                                    aria-label={`Harga satuan baris ${n}`}
                                    aria-invalid={issues.unit_price ? true : undefined}
                                    aria-describedby={
                                        [
                                            issues.unit_price ? `${lineFieldId(line.key, 'unit_price')}-error` : null,
                                            line.last_purchase_price !== null
                                                ? `${lineFieldId(line.key, 'unit_price')}-hint`
                                                : null,
                                        ]
                                            .filter(Boolean)
                                            .join(' ') || undefined
                                    }
                                    className="h-11 text-right tabular-nums shadow-none md:h-9"
                                    inputMode="numeric"
                                    autoComplete="off"
                                    placeholder="0"
                                    value={groupDigits(line.unit_price)}
                                    onChange={(event) =>
                                        onEdit(line.key, { unit_price: digitsOnly(event.target.value) })
                                    }
                                />
                                {line.last_purchase_price !== null && (
                                    <p
                                        id={`${lineFieldId(line.key, 'unit_price')}-hint`}
                                        className="text-xs text-muted-foreground"
                                        data-test="last-price-hint"
                                    >
                                        {lastPriceHint(line.last_purchase_price)}
                                    </p>
                                )}
                                <InputError
                                    id={`${lineFieldId(line.key, 'unit_price')}-error`}
                                    message={issues.unit_price}
                                />
                            </div>
                            <div className="col-span-2 grid content-start gap-1 md:col-span-1 md:text-right">
                                <span className="text-xs text-muted-foreground">Jumlah</span>
                                <span
                                    className="flex min-h-11 items-center font-medium tabular-nums md:min-h-9 md:justify-end"
                                    data-test="row-amount"
                                >
                                    {amount === null ? '—' : formatRupiah(amount)}
                                </span>
                            </div>
                        </div>

                        <div className="grid gap-3 pl-11 md:grid-cols-2">
                            <div className="grid content-start gap-1">
                                <Label
                                    htmlFor={lineFieldId(line.key, 'into_stock')}
                                    className="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-normal md:min-h-9"
                                >
                                    <Checkbox
                                        id={lineFieldId(line.key, 'into_stock')}
                                        checked={enterable && line.into_stock}
                                        disabled={!enterable}
                                        aria-describedby={
                                            !enterable
                                                ? `${lineFieldId(line.key, 'into_stock')}-hint`
                                                : issues.into_stock
                                                  ? `${lineFieldId(line.key, 'into_stock')}-error`
                                                  : undefined
                                        }
                                        aria-label={`Masuk stok baris ${n}`}
                                        onCheckedChange={(next) => onEdit(line.key, { into_stock: next === true })}
                                    />
                                    <span>Masuk stok</span>
                                </Label>
                                {!enterable && (
                                    <p
                                        id={`${lineFieldId(line.key, 'into_stock')}-hint`}
                                        className="text-xs text-muted-foreground"
                                    >
                                        {stockReason(line)}
                                    </p>
                                )}
                                <InputError
                                    id={`${lineFieldId(line.key, 'into_stock')}-error`}
                                    message={issues.into_stock}
                                />
                            </div>
                            {items.length > 0 && (
                                <div className="grid content-start gap-1">
                                    <Label
                                        htmlFor={lineFieldId(line.key, 'project_item_id')}
                                        className="text-xs text-muted-foreground"
                                    >
                                        Barang proyek
                                    </Label>
                                    <Select
                                        value={line.project_item_id === null ? NONE : String(line.project_item_id)}
                                        onValueChange={(next) =>
                                            onEdit(line.key, { project_item_id: next === NONE ? null : Number(next) })
                                        }
                                    >
                                        <SelectTrigger
                                            id={lineFieldId(line.key, 'project_item_id')}
                                            aria-label={`Barang proyek baris ${n}`}
                                            className="w-full data-[size=default]:h-11 md:data-[size=default]:h-9"
                                            aria-invalid={issues.project_item_id ? true : undefined}
                                        >
                                            <SelectValue placeholder="Tanpa tautan" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value={NONE}>Tanpa tautan</SelectItem>
                                            {items.map((item) => (
                                                <SelectItem key={item.id} value={String(item.id)}>
                                                    {item.name} ({item.unit})
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={issues.project_item_id} />
                                </div>
                            )}
                        </div>
                    </li>
                );
            })}
        </ol>
    );
}
