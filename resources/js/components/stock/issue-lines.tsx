import { X } from 'lucide-react';
import InputError from '@/components/input-error';
import { ProductPhoto } from '@/components/products/product-photo';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatQuantity } from '@/lib/format';

/** A line of S-46 as it is shown. */
export type IssueDisplayLine = {
    key: string;
    no: number;
    name: string;
    code: string;
    photoUrl: string | null;
    unit: string;
    /** What the company holds now (canonical), from the preloaded data. */
    available: string;
    quantity: string;
    /** *Stok tidak cukup: tersedia {n} {satuan}.* from the preloaded quantity or the server's answer. */
    error: string | null;
};

type Callbacks = {
    onQuantity: (key: string, text: string) => void;
    onRemove: (key: string) => void;
};

const availableText = (line: IssueDisplayLine): string => `tersedia ${formatQuantity(line.available, line.unit)}`;

function QuantityInput({ line, onQuantity }: { line: IssueDisplayLine } & Pick<Callbacks, 'onQuantity'>) {
    const id = `qty-${line.key}`;

    return (
        <Input
            id={id}
            inputMode="decimal"
            autoComplete="off"
            value={line.quantity}
            aria-label={`Dikeluarkan ${line.name}`}
            aria-invalid={line.error ? true : undefined}
            aria-describedby={line.error ? `${id}-error` : undefined}
            data-test="issue-quantity"
            className="h-11 w-28 text-right tabular-nums md:h-9"
            onChange={(event) => onQuantity(line.key, event.target.value)}
        />
    );
}

function RemoveButton({ line, onRemove }: { line: IssueDisplayLine } & Pick<Callbacks, 'onRemove'>) {
    return (
        <Button
            type="button"
            variant="ghost"
            size="icon"
            className="size-11 shrink-0 md:size-9"
            aria-label={`Hapus ${line.name}`}
            data-test="issue-remove"
            onClick={() => onRemove(line.key)}
        >
            <X aria-hidden="true" />
        </Button>
    );
}

/** Phone and tablet: one card per line with its No. and photo first (docs/04-UI-UX.md §8.10). */
export function IssueLineRows({ lines, ...callbacks }: { lines: IssueDisplayLine[] } & Callbacks) {
    return (
        <ul className="divide-y divide-border border-y border-border" data-test="issue-lines">
            {lines.map((line) => (
                <li key={line.key} className="flex gap-3 py-3" data-test={`issue-line-${line.no}`}>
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
                                <span className="text-muted-foreground"> · {line.code}</span>
                            </p>
                            <p className="text-sm text-muted-foreground" data-test="issue-available">
                                {availableText(line)}
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Label htmlFor={`qty-${line.key}`} className="text-sm font-normal">
                                Dikeluarkan
                            </Label>
                            <QuantityInput line={line} onQuantity={callbacks.onQuantity} />
                            <span className="text-sm text-muted-foreground">{line.unit}</span>
                        </div>
                        <InputError id={`qty-${line.key}-error`} message={line.error ?? undefined} />
                    </div>
                    <RemoveButton line={line} onRemove={callbacks.onRemove} />
                </li>
            ))}
        </ul>
    );
}

/** Desktop: the lines table (No., photo, product, available, issued). */
export function IssueLineTable({ lines, ...callbacks }: { lines: IssueDisplayLine[] } & Callbacks) {
    return (
        <Table data-test="issue-lines">
            <TableHeader>
                <TableRow className="hover:bg-transparent">
                    <TableHead className="w-12 text-right">No.</TableHead>
                    <TableHead className="w-14">Foto</TableHead>
                    <TableHead>Barang</TableHead>
                    <TableHead className="text-right">Tersedia</TableHead>
                    <TableHead className="text-right">Dikeluarkan</TableHead>
                    <TableHead className="w-12">
                        <span className="sr-only">Hapus</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {lines.map((line) => (
                    <TableRow key={line.key} data-test={`issue-line-${line.no}`} className="align-top">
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
                        <TableCell className="text-right whitespace-nowrap tabular-nums" data-test="issue-available">
                            {formatQuantity(line.available, line.unit)}
                        </TableCell>
                        <TableCell className="text-right whitespace-normal">
                            <div className="grid justify-items-end gap-1">
                                <QuantityInput line={line} onQuantity={callbacks.onQuantity} />
                                <InputError id={`qty-${line.key}-error`} message={line.error ?? undefined} />
                            </div>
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
