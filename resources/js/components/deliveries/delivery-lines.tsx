import { TriangleAlert } from 'lucide-react';
import InputError from '@/components/input-error';
import { ProductPhoto } from '@/components/products/product-photo';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { SOURCE_LABELS, DELIVERY_MESSAGES, stockCovers, stockText } from '@/lib/delivery';
import type { FormValues, LineProblem } from '@/lib/delivery';
import { formatQuantity } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { DeliverySource, FormItem } from '@/types/delivery';

type Callbacks = {
    items: FormItem[];
    values: FormValues;
    problems: Record<number, LineProblem>;
    onQuantity: (id: number, text: string) => void;
    onSource: (id: number, source: DeliverySource) => void;
    onSerial: (id: number, text: string) => void;
};

const orderedText = (item: FormItem): string =>
    `Dipesan ${formatQuantity(item.ordered, item.unit)} · sisa ${formatQuantity(item.remaining)}`;

function QuantityInput({
    item,
    values,
    problems,
    onQuantity,
    className,
}: { item: FormItem; className?: string } & Pick<Callbacks, 'values' | 'problems' | 'onQuantity'>) {
    const id = `delivery-qty-${item.id}`;
    const error = problems[item.id]?.quantity;

    return (
        <Input
            id={id}
            inputMode="decimal"
            autoComplete="off"
            value={values.lines[item.id]?.quantity ?? ''}
            aria-label={`Dikirim ${item.name}`}
            aria-invalid={error ? true : undefined}
            aria-describedby={error ? `${id}-error` : undefined}
            data-test="delivery-quantity"
            className={cn('h-11 w-28 text-right tabular-nums md:h-9', className)}
            onChange={(event) => onQuantity(item.id, event.target.value)}
        />
    );
}

function SourceSelect({
    item,
    values,
    onSource,
    className,
}: { item: FormItem; className?: string } & Pick<Callbacks, 'values' | 'onSource'>) {
    const source: DeliverySource = item.tracked ? (values.lines[item.id]?.source ?? 'stock') : 'direct';

    return (
        <Select
            value={source}
            disabled={!item.tracked}
            onValueChange={(next) => onSource(item.id, next as DeliverySource)}
        >
            <SelectTrigger
                id={`delivery-source-${item.id}`}
                aria-label={`Sumber ${item.name}`}
                data-test="delivery-source"
                className={cn('w-full data-[size=default]:h-11 md:data-[size=default]:h-9', className)}
            >
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {(['stock', 'direct'] as const).map((value) => (
                    <SelectItem key={value} value={value}>
                        {SOURCE_LABELS[value]}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

function SerialInput({
    item,
    values,
    onSerial,
    className,
    placeholder,
}: { item: FormItem; className?: string; placeholder?: string } & Pick<Callbacks, 'values' | 'onSerial'>) {
    return (
        // IS-22: a scan in this field fills only the field (data-scan-fill): no lookup, no add, no commit.
        <Input
            id={`delivery-serial-${item.id}`}
            value={values.lines[item.id]?.serial ?? ''}
            maxLength={1000}
            autoComplete="off"
            placeholder={placeholder}
            aria-label={`No. seri ${item.name}`}
            data-scan-fill=""
            data-test="delivery-serial"
            className={cn('h-11 md:h-9', className)}
            onChange={(event) => onSerial(item.id, event.target.value)}
        />
    );
}

/** What a line says about the stock it would draw on; a shortage is reported again, with the numbers, when finalizing (M16). */
function StockNote({ item, values }: { item: FormItem } & Pick<Callbacks, 'values'>) {
    if (!item.tracked) {
        return <p className="text-sm text-muted-foreground">{DELIVERY_MESSAGES.notTracked}</p>;
    }
    const line = values.lines[item.id];
    if (line?.source !== 'stock') {
        return null;
    }
    const covers = stockCovers(item, line);

    return (
        <p
            className={cn(
                'flex items-start gap-1.5 text-sm',
                covers === false ? 'text-warning' : 'text-muted-foreground',
            )}
            data-test="delivery-stock"
        >
            {covers === false && <TriangleAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />}
            <span>
                {stockText(item)}
                {covers === false && '. Kurang dari jumlah ini.'}
            </span>
        </p>
    );
}

function Name({ item }: { item: FormItem }) {
    return (
        <>
            <p className="font-medium break-words">
                {item.name}
                {item.product_code && <span className="text-muted-foreground"> · {item.product_code}</span>}
            </p>
            {item.specification && <p className="text-sm break-words text-muted-foreground">{item.specification}</p>}
        </>
    );
}

/** Phone and tablet: one card per item with its No. and photo first (docs/04-UI-UX.md §8.8). */
export function DeliveryLineRows({ items, ...callbacks }: Callbacks) {
    return (
        <ul className="divide-y divide-border border-y border-border" data-test="delivery-lines">
            {items.map((item, index) => {
                const problem = callbacks.problems[item.id];

                return (
                    <li key={item.id} className="flex gap-3 py-3" data-test={`delivery-line-${index + 1}`}>
                        <span
                            className="w-8 shrink-0 pt-1 text-right text-sm text-muted-foreground tabular-nums"
                            data-test="list-row-number"
                        >
                            {index + 1}.
                        </span>
                        <ProductPhoto src={item.photo_url} size={48} />
                        <div className="grid min-w-0 flex-1 gap-3">
                            <div className="grid gap-0.5">
                                <Name item={item} />
                                <p className="text-sm text-muted-foreground">{orderedText(item)}</p>
                            </div>
                            <div className="flex items-center gap-2">
                                <Label htmlFor={`delivery-qty-${item.id}`} className="text-sm font-normal">
                                    Dikirim
                                </Label>
                                <QuantityInput item={item} {...callbacks} />
                                <span className="text-sm text-muted-foreground">{item.unit}</span>
                            </div>
                            <InputError id={`delivery-qty-${item.id}-error`} message={problem?.quantity} />
                            <div className="grid gap-2">
                                <Label htmlFor={`delivery-source-${item.id}`} className="text-sm font-normal">
                                    Sumber
                                </Label>
                                <SourceSelect item={item} {...callbacks} />
                                <StockNote item={item} values={callbacks.values} />
                                <InputError message={problem?.source ?? problem?.line} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor={`delivery-serial-${item.id}`} className="text-sm font-normal">
                                    No. seri (opsional)
                                </Label>
                                <SerialInput item={item} {...callbacks} />
                            </div>
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}

/** Desktop: the lines table, *No.* first. */
export function DeliveryLineTable({ items, ...callbacks }: Callbacks) {
    return (
        <Table data-test="delivery-lines">
            <TableHeader>
                <TableRow className="hover:bg-transparent">
                    <TableHead className="w-12 text-right">No.</TableHead>
                    <TableHead>Barang</TableHead>
                    <TableHead className="w-28 text-right">Dikirim</TableHead>
                    <TableHead className="w-56">Sumber dan No. seri</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {items.map((item, index) => {
                    const problem = callbacks.problems[item.id];

                    return (
                        <TableRow key={item.id} className="align-top" data-test={`delivery-line-${index + 1}`}>
                            <TableCell
                                className="text-right text-muted-foreground tabular-nums"
                                data-test="list-row-number"
                            >
                                {index + 1}
                            </TableCell>
                            <TableCell className="whitespace-normal">
                                <div className="flex items-start gap-3">
                                    <ProductPhoto src={item.photo_url} size={40} />
                                    <div className="grid min-w-0 gap-0.5">
                                        <Name item={item} />
                                        <p className="text-sm text-muted-foreground">{orderedText(item)}</p>
                                    </div>
                                </div>
                            </TableCell>
                            <TableCell className="text-right whitespace-normal">
                                <div className="grid justify-items-end gap-1">
                                    <QuantityInput item={item} {...callbacks} />
                                    <InputError id={`delivery-qty-${item.id}-error`} message={problem?.quantity} />
                                </div>
                            </TableCell>
                            <TableCell className="whitespace-normal">
                                <div className="grid gap-1">
                                    <SourceSelect item={item} {...callbacks} />
                                    <StockNote item={item} values={callbacks.values} />
                                    <InputError message={problem?.source ?? problem?.line} />
                                    <SerialInput item={item} {...callbacks} placeholder="No. seri (opsional)" />
                                </div>
                            </TableCell>
                        </TableRow>
                    );
                })}
            </TableBody>
        </Table>
    );
}
