import { X } from 'lucide-react';
import { ProductPhoto } from '@/components/products/product-photo';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { statusText } from '@/lib/count';
import type { LineStatus } from '@/lib/count';
import { cn } from '@/lib/utils';

/** A line of the count screen S-47 as it is shown. The system quantity is never part of it (BR-106). */
export type CountDisplayLine = {
    productId: number;
    no: number;
    name: string;
    code: string;
    photoUrl: string | null;
    unit: string;
    typed: string;
    status: LineStatus;
    error: string | null;
};

type Callbacks = {
    highlight: number | null;
    onType: (productId: number, text: string) => void;
    onSettle: (productId: number) => void;
    onRemove: (productId: number) => void;
};

export const countInputId = (productId: number): string => `count-qty-${productId}`;
export const countRowId = (productId: number): string => `count-line-${productId}`;

function Status({ line }: { line: CountDisplayLine }) {
    const text = statusText(line);
    const bad = line.status === 'unsaved' || line.status === 'error';

    return (
        <span
            id={`${countInputId(line.productId)}-status`}
            data-test="count-status"
            data-status={line.status}
            role={bad ? 'alert' : undefined}
            className={cn('text-sm', bad ? 'text-destructive' : 'text-muted-foreground')}
        >
            {text}
        </span>
    );
}

function CountInput({ line, onType, onSettle }: { line: CountDisplayLine } & Pick<Callbacks, 'onType' | 'onSettle'>) {
    return (
        <Input
            id={countInputId(line.productId)}
            inputMode="decimal"
            autoComplete="off"
            value={line.typed}
            aria-label={`Dihitung ${line.name}`}
            aria-invalid={line.status === 'error' ? true : undefined}
            aria-describedby={`${countInputId(line.productId)}-status`}
            data-test="count-quantity"
            className="h-11 w-28 text-right tabular-nums md:h-9"
            onChange={(event) => onType(line.productId, event.target.value)}
            onBlur={() => onSettle(line.productId)}
        />
    );
}

function RemoveButton({ line, onRemove }: { line: CountDisplayLine } & Pick<Callbacks, 'onRemove'>) {
    return (
        <Button
            type="button"
            variant="ghost"
            size="icon"
            className="size-11 shrink-0 md:size-9"
            aria-label={`Kembalikan ${line.name} ke belum dihitung`}
            data-test="count-remove"
            onClick={() => onRemove(line.productId)}
        >
            <X aria-hidden="true" />
        </Button>
    );
}

/** Phone and tablet: one card per line with its No. and photo first (docs/04-UI-UX.md §8.11). */
export function CountLineRows({ lines, highlight, ...callbacks }: { lines: CountDisplayLine[] } & Callbacks) {
    return (
        <ul className="divide-y divide-border border-y border-border" data-test="count-lines">
            {lines.map((line) => (
                <li
                    key={line.productId}
                    id={countRowId(line.productId)}
                    className={cn('flex gap-3 py-3 transition-colors', highlight === line.productId && 'bg-muted/60')}
                    data-test={`count-line-${line.no}`}
                >
                    <span
                        className="w-8 shrink-0 pt-1 text-right text-sm text-muted-foreground tabular-nums"
                        data-test="list-row-number"
                    >
                        {line.no}.
                    </span>
                    <ProductPhoto src={line.photoUrl} size={48} />
                    <div className="grid min-w-0 flex-1 gap-2">
                        <p className="font-medium break-words">
                            {line.name}
                            <span className="text-muted-foreground"> · {line.code}</span>
                        </p>
                        <div className="flex flex-wrap items-center gap-2">
                            <Label htmlFor={countInputId(line.productId)} className="text-sm font-normal">
                                Dihitung
                            </Label>
                            <CountInput line={line} onType={callbacks.onType} onSettle={callbacks.onSettle} />
                            <span className="text-sm text-muted-foreground">{line.unit}</span>
                            <Status line={line} />
                        </div>
                    </div>
                    <RemoveButton line={line} onRemove={callbacks.onRemove} />
                </li>
            ))}
        </ul>
    );
}

/** Desktop: the lines table (No., photo, product, counted, status). */
export function CountLineTable({ lines, highlight, ...callbacks }: { lines: CountDisplayLine[] } & Callbacks) {
    return (
        <Table data-test="count-lines">
            <TableHeader>
                <TableRow className="hover:bg-transparent">
                    <TableHead className="w-12 text-right">No.</TableHead>
                    <TableHead className="w-14">Foto</TableHead>
                    <TableHead>Barang</TableHead>
                    <TableHead className="text-right">Dihitung</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead className="w-12">
                        <span className="sr-only">Kembalikan</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {lines.map((line) => (
                    <TableRow
                        key={line.productId}
                        id={countRowId(line.productId)}
                        data-test={`count-line-${line.no}`}
                        className={cn('align-top', highlight === line.productId && 'bg-muted/60')}
                    >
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
                            <p className="text-sm text-muted-foreground">{line.code}</p>
                        </TableCell>
                        <TableCell className="text-right whitespace-nowrap">
                            <div className="flex items-center justify-end gap-2">
                                <CountInput line={line} onType={callbacks.onType} onSettle={callbacks.onSettle} />
                                <span className="text-sm text-muted-foreground">{line.unit}</span>
                            </div>
                        </TableCell>
                        <TableCell className="whitespace-normal">
                            <Status line={line} />
                        </TableCell>
                        <TableCell>
                            <RemoveButton line={line} onRemove={callbacks.onRemove} />
                        </TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}
