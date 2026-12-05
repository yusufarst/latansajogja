import { X } from 'lucide-react';
import InputError from '@/components/input-error';
import { ProductPhoto } from '@/components/products/product-photo';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatQuantity } from '@/lib/format';
import { digitsOnly, groupDigits } from '@/lib/money-input';

/** A line of S-45 as it is shown, from a purchase line or from a scanned product. */
export type DisplayLine = {
    key: string;
    no: number;
    name: string;
    code: string | null;
    photoUrl: string | null;
    unit: string;
    /** From a purchase: ordered and remaining (canonical). */
    ordered: string | null;
    remaining: string | null;
    intoStock: boolean;
    quantity: string;
    /** Digits of the cost per unit as shown; empty means the default applies. */
    cost: string;
    removable: boolean;
    /** Nothing is left to receive on this purchase line. */
    locked: boolean;
    errors: Partial<Record<'quantity' | 'unit_cost' | 'line', string>>;
};

const ARRIVAL_ONLY = 'Langsung ke klien · dicatat datang saja';

const orderedText = (line: DisplayLine): string | null =>
    line.ordered === null || line.remaining === null
        ? null
        : `Dipesan ${formatQuantity(line.ordered, line.unit)} · sisa ${formatQuantity(line.remaining)}`;

type Callbacks = {
    canSeeCosts: boolean;
    onQuantity: (key: string, text: string) => void;
    onCost: (key: string, digits: string) => void;
    onRemove: (key: string) => void;
};

function QuantityInput({
    line,
    onQuantity,
    className,
}: { line: DisplayLine } & Pick<Callbacks, 'onQuantity'> & { className?: string }) {
    const id = `qty-${line.key}`;

    return (
        <>
            <Input
                id={id}
                inputMode="decimal"
                autoComplete="off"
                value={line.quantity}
                disabled={line.locked}
                aria-label={`Diterima ${line.name}`}
                aria-invalid={line.errors.quantity ? true : undefined}
                aria-describedby={line.errors.quantity ? `${id}-error` : undefined}
                data-test="receipt-quantity"
                className={className ?? 'h-11 w-28 text-right tabular-nums md:h-9'}
                onChange={(event) => onQuantity(line.key, event.target.value)}
            />
        </>
    );
}

function CostInput({
    line,
    onCost,
    className,
}: { line: DisplayLine } & Pick<Callbacks, 'onCost'> & { className?: string }) {
    const id = `cost-${line.key}`;

    return (
        <Input
            id={id}
            inputMode="numeric"
            autoComplete="off"
            value={groupDigits(line.cost)}
            placeholder="Otomatis"
            aria-label={`Harga satuan ${line.name}`}
            aria-invalid={line.errors.unit_cost ? true : undefined}
            aria-describedby={line.errors.unit_cost ? `${id}-error` : undefined}
            data-test="receipt-cost"
            className={className ?? 'h-11 w-32 text-right tabular-nums md:h-9'}
            onChange={(event) => onCost(line.key, digitsOnly(event.target.value))}
        />
    );
}

function LineErrors({ line }: { line: DisplayLine }) {
    return (
        <>
            <InputError id={`qty-${line.key}-error`} message={line.errors.quantity} />
            <InputError id={`cost-${line.key}-error`} message={line.errors.unit_cost} />
            <InputError message={line.errors.line} />
        </>
    );
}

function RemoveButton({ line, onRemove }: { line: DisplayLine } & Pick<Callbacks, 'onRemove'>) {
    if (!line.removable) {
        return null;
    }

    return (
        <Button
            type="button"
            variant="ghost"
            size="icon"
            className="size-11 shrink-0 md:size-9"
            aria-label={`Hapus ${line.name}`}
            data-test="receipt-remove"
            onClick={() => onRemove(line.key)}
        >
            <X aria-hidden="true" />
        </Button>
    );
}

/** Phone and tablet: one card per line with its No. and photo first (docs/04-UI-UX.md §8.10). */
export function ReceiptLineRows({ lines, ...callbacks }: { lines: DisplayLine[] } & Callbacks) {
    return (
        <ul className="divide-y divide-border border-y border-border" data-test="receipt-lines">
            {lines.map((line) => (
                <li key={line.key} className="flex gap-3 py-3" data-test={`receipt-line-${line.no}`}>
                    <span
                        className="w-8 shrink-0 pt-1 text-right text-sm text-muted-foreground tabular-nums"
                        data-test="list-row-number"
                    >
                        {line.no}.
                    </span>
                    <ProductPhoto src={line.photoUrl} size={48} />
                    <div className="grid min-w-0 flex-1 gap-2">
                        <div className="grid gap-0.5">
                            <p className="font-medium break-words">
                                {line.name}
                                {line.code && <span className="text-muted-foreground"> · {line.code}</span>}
                            </p>
                            {orderedText(line) && <p className="text-sm text-muted-foreground">{orderedText(line)}</p>}
                            {!line.intoStock && <p className="text-sm text-muted-foreground">{ARRIVAL_ONLY}</p>}
                        </div>
                        <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                            <div className="flex items-center gap-2">
                                <Label htmlFor={`qty-${line.key}`} className="text-sm font-normal">
                                    Diterima
                                </Label>
                                <QuantityInput line={line} onQuantity={callbacks.onQuantity} />
                            </div>
                            {callbacks.canSeeCosts && line.intoStock && (
                                <div className="flex items-center gap-2">
                                    <Label htmlFor={`cost-${line.key}`} className="text-sm font-normal">
                                        Harga satuan
                                    </Label>
                                    <CostInput line={line} onCost={callbacks.onCost} />
                                </div>
                            )}
                        </div>
                        <LineErrors line={line} />
                    </div>
                    <RemoveButton line={line} onRemove={callbacks.onRemove} />
                </li>
            ))}
        </ul>
    );
}

/** Desktop: the lines table (No., photo, product, ordered, remaining, received, cost per unit). */
export function ReceiptLineTable({ lines, ...callbacks }: { lines: DisplayLine[] } & Callbacks) {
    const fromPurchase = lines.some((line) => line.ordered !== null);

    return (
        <Table data-test="receipt-lines">
            <TableHeader>
                <TableRow className="hover:bg-transparent">
                    <TableHead className="w-12 text-right">No.</TableHead>
                    <TableHead className="w-14">Foto</TableHead>
                    <TableHead>Barang</TableHead>
                    {fromPurchase && <TableHead className="text-right">Dipesan</TableHead>}
                    {fromPurchase && <TableHead className="text-right">Sisa</TableHead>}
                    <TableHead className="text-right">Diterima</TableHead>
                    {callbacks.canSeeCosts && <TableHead className="text-right">Harga satuan</TableHead>}
                    <TableHead className="w-12">
                        <span className="sr-only">Hapus</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {lines.map((line) => (
                    <TableRow key={line.key} data-test={`receipt-line-${line.no}`} className="align-top">
                        <TableCell
                            className="text-right text-muted-foreground tabular-nums"
                            data-test="list-row-number"
                        >
                            {line.no}
                        </TableCell>
                        <TableCell>
                            <ProductPhoto src={line.photoUrl} size={40} />
                        </TableCell>
                        <TableCell className="max-w-80 whitespace-normal">
                            <p className="font-medium break-words">{line.name}</p>
                            {line.code && <p className="text-sm text-muted-foreground">{line.code}</p>}
                            {!line.intoStock && <p className="text-sm text-muted-foreground">{ARRIVAL_ONLY}</p>}
                        </TableCell>
                        {fromPurchase && (
                            <TableCell className="text-right whitespace-nowrap tabular-nums">
                                {line.ordered === null ? '' : formatQuantity(line.ordered, line.unit)}
                            </TableCell>
                        )}
                        {fromPurchase && (
                            <TableCell className="text-right whitespace-nowrap tabular-nums">
                                {line.remaining === null ? '' : formatQuantity(line.remaining)}
                            </TableCell>
                        )}
                        <TableCell className="text-right whitespace-normal">
                            <div className="grid justify-items-end gap-1">
                                <QuantityInput line={line} onQuantity={callbacks.onQuantity} />
                                <InputError id={`qty-${line.key}-error`} message={line.errors.quantity} />
                                <InputError message={line.errors.line} />
                            </div>
                        </TableCell>
                        {callbacks.canSeeCosts && (
                            <TableCell className="text-right whitespace-normal">
                                {line.intoStock ? (
                                    <div className="grid justify-items-end gap-1">
                                        <CostInput line={line} onCost={callbacks.onCost} />
                                        <InputError id={`cost-${line.key}-error`} message={line.errors.unit_cost} />
                                    </div>
                                ) : null}
                            </TableCell>
                        )}
                        <TableCell>
                            <RemoveButton line={line} onRemove={callbacks.onRemove} />
                        </TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}
