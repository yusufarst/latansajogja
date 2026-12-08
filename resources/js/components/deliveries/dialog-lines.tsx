import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dialogLineProblem } from '@/lib/delivery';
import type { DialogLine } from '@/lib/delivery';

/**
 * The numbered quantity lines of a dialog (a return, a handover): the name and what is left above, the quantity beside
 * its label below, so a 360 px sheet never wraps awkwardly. `caption` says what the limit means for that line.
 */
export function DialogLines({
    idPrefix,
    label,
    lines,
    caption,
    over,
    errors,
    onQuantity,
}: {
    idPrefix: string;
    label: string;
    lines: DialogLine[];
    caption: (line: DialogLine) => string;
    over?: (remaining: string, unit: string) => string;
    errors: Record<number, string>;
    onQuantity: (id: number, text: string) => void;
}) {
    return (
        <ul className="divide-y divide-border border-y border-border" data-test={`${idPrefix}-lines`}>
            {lines.map((line, index) => {
                const problem = dialogLineProblem(line, over) ?? errors[line.id];
                const id = `${idPrefix}-qty-${line.id}`;

                return (
                    <li key={line.id} className="flex gap-3 py-3" data-test={`${idPrefix}-line-${index + 1}`}>
                        <span className="w-6 shrink-0 pt-1 text-right text-sm text-muted-foreground tabular-nums">
                            {index + 1}.
                        </span>
                        <div className="grid min-w-0 flex-1 gap-2">
                            <div className="grid gap-0.5">
                                <p className="font-medium break-words">{line.name}</p>
                                <p className="text-sm text-muted-foreground">{caption(line)}</p>
                            </div>
                            <div className="flex items-center gap-2">
                                <Label htmlFor={id} className="text-sm font-normal">
                                    {label}
                                </Label>
                                <Input
                                    id={id}
                                    inputMode="decimal"
                                    autoComplete="off"
                                    value={line.quantity}
                                    aria-label={`${label} ${line.name}`}
                                    aria-invalid={problem ? true : undefined}
                                    aria-describedby={problem ? `${id}-error` : undefined}
                                    data-test={`${idPrefix}-quantity`}
                                    className="h-11 w-28 text-right tabular-nums md:h-9"
                                    onChange={(event) => onQuantity(line.id, event.target.value)}
                                />
                                <span className="text-sm text-muted-foreground">{line.unit}</span>
                            </div>
                            <InputError id={`${id}-error`} message={problem ?? undefined} />
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}
