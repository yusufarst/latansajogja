import { TriangleAlert } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { actions } from '@/lib/actions';
import { detectHeader, IGNORE_LABEL, mappingReady, parsePasted, pasteFieldLabels, setColumn } from '@/lib/paste-items';
import type { ColumnChoice, ColumnMapping, PastedValues } from '@/lib/paste-items';

const PREVIEW_ROWS = 30;

const choiceValue = (choice: ColumnChoice): string => choice ?? '';

/**
 * A-PRJ-05 *Tempel dari Excel*: the pasted table with one select per column. Columns start unmapped (nothing is guessed);
 * a title row is detected and only offered; cells that cannot be read are flagged in the preview; the rows go into the
 * unsaved grid and nothing is sent until Simpan.
 */
export function PasteDialog({
    rows,
    onInsert,
    onClose,
}: {
    /** The pasted cells, or null while the dialog is closed. */
    rows: string[][] | null;
    onInsert: (values: PastedValues[]) => void;
    onClose: () => void;
}) {
    return (
        <Dialog open={rows !== null} onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-4xl" data-test="paste-dialog">
                {rows && (
                    <PasteForm
                        key={rows.map((r) => r.join('\t')).join('\n')}
                        rows={rows}
                        onInsert={onInsert}
                        onClose={onClose}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function PasteForm({
    rows,
    onInsert,
    onClose,
}: {
    rows: string[][];
    onInsert: (values: PastedValues[]) => void;
    onClose: () => void;
}) {
    const columns = Math.max(...rows.map((row) => row.length));
    const header = useMemo(() => detectHeader(rows[0] ?? []), [rows]);
    const [mapping, setMapping] = useState<ColumnMapping>(() => Array.from({ length: columns }, () => null));
    const [skipFirst, setSkipFirst] = useState(false);
    const [skipBad, setSkipBad] = useState(false);

    const parsed = useMemo(() => parsePasted(rows, mapping, skipFirst), [rows, mapping, skipFirst]);
    const ready = mappingReady(mapping);
    const bad = parsed.filter((row) => row.values === null);
    const good = parsed.flatMap((row) => (row.values ? [row.values] : []));
    const blocked = !ready || parsed.length === 0 || (bad.length > 0 && !skipBad) || good.length === 0;
    const reason = !ready
        ? 'Pilih kolom Nama dan Qty dulu.'
        : bad.length > 0 && !skipBad
          ? `Perbaiki sel yang ditandai di Excel lalu tempel lagi, atau lewati ${bad.length} baris yang bermasalah.`
          : null;

    return (
        <>
            <DialogHeader>
                <DialogTitle>{actions['A-PRJ-05'].label}</DialogTitle>
                <DialogDescription>
                    Pilih isi tiap kolom. Baris masuk ke tabel yang belum disimpan; tidak ada yang dikirim sebelum
                    Simpan.
                </DialogDescription>
            </DialogHeader>

            {header && (
                <div
                    className="flex flex-wrap items-center gap-3 rounded-md border border-border bg-muted/50 p-3 text-sm"
                    data-test="paste-header-found"
                >
                    <span>Baris pertama tampak seperti judul kolom.</span>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11 md:min-h-9"
                        onClick={() => {
                            setMapping(Array.from({ length: columns }, (_, i) => header[i] ?? null));
                            setSkipFirst(true);
                        }}
                    >
                        Pakai judul kolom
                    </Button>
                </div>
            )}

            <div className="flex min-h-11 items-center gap-3 md:min-h-9">
                <Checkbox
                    id="paste-skip-first"
                    checked={skipFirst}
                    onCheckedChange={(checked) => setSkipFirst(checked === true)}
                />
                <Label htmlFor="paste-skip-first" className="font-normal">
                    Baris pertama adalah judul kolom (tidak dimasukkan)
                </Label>
            </div>

            <div className="overflow-x-auto rounded-md border border-border" data-test="paste-preview">
                <table className="w-full min-w-max text-sm">
                    <thead>
                        <tr className="border-b border-border bg-muted/50 align-top">
                            <th scope="col" className="px-2 py-2 text-right font-medium text-muted-foreground">
                                No.
                            </th>
                            {Array.from({ length: columns }, (_, column) => (
                                <th key={column} scope="col" className="px-2 py-2 text-left font-normal">
                                    <label className="sr-only" htmlFor={`paste-col-${column}`}>
                                        Kolom {column + 1}
                                    </label>
                                    <select
                                        id={`paste-col-${column}`}
                                        value={choiceValue(mapping[column])}
                                        onChange={(event) =>
                                            setMapping((current) =>
                                                setColumn(
                                                    current,
                                                    column,
                                                    event.target.value === ''
                                                        ? null
                                                        : (event.target.value as ColumnChoice),
                                                ),
                                            )
                                        }
                                        className="h-11 w-full min-w-32 rounded-md border border-input bg-background px-2 text-base md:h-9 md:text-sm"
                                    >
                                        <option value="">Pilih kolom</option>
                                        {(Object.keys(pasteFieldLabels) as (keyof typeof pasteFieldLabels)[]).map(
                                            (field) => (
                                                <option key={field} value={field}>
                                                    {pasteFieldLabels[field]}
                                                </option>
                                            ),
                                        )}
                                        <option value="ignore">{IGNORE_LABEL}</option>
                                    </select>
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {(skipFirst ? rows.slice(1) : rows).slice(0, PREVIEW_ROWS).map((cells, index) => {
                            const row = parsed[index];

                            return (
                                <tr
                                    key={index}
                                    className="border-b border-border last:border-0"
                                    data-test="paste-row"
                                    data-bad={row?.values === null ? 'true' : undefined}
                                >
                                    <td className="px-2 py-1.5 text-right align-top text-muted-foreground tabular-nums">
                                        {index + 1}
                                    </td>
                                    {Array.from({ length: columns }, (_, column) => {
                                        const problem = row?.problems[column];

                                        return (
                                            <td
                                                key={column}
                                                data-bad={problem ? 'true' : undefined}
                                                className={
                                                    problem
                                                        ? 'bg-destructive-tint px-2 py-1.5 align-top text-destructive-strong'
                                                        : 'px-2 py-1.5 align-top'
                                                }
                                            >
                                                <span className="break-words">{cells[column] ?? ''}</span>
                                                {problem && (
                                                    <span className="mt-0.5 flex items-start gap-1 text-xs">
                                                        <TriangleAlert
                                                            className="mt-0.5 size-3 shrink-0"
                                                            aria-hidden="true"
                                                        />
                                                        {problem}
                                                    </span>
                                                )}
                                            </td>
                                        );
                                    })}
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
            {parsed.length > PREVIEW_ROWS && (
                <p className="text-sm text-muted-foreground">
                    Menampilkan {PREVIEW_ROWS} dari {parsed.length} baris; semuanya ikut dimasukkan.
                </p>
            )}

            {bad.length > 0 && (
                <div className="flex min-h-11 items-center gap-3 md:min-h-9" data-test="paste-bad">
                    <Checkbox
                        id="paste-skip-bad"
                        checked={skipBad}
                        onCheckedChange={(checked) => setSkipBad(checked === true)}
                    />
                    <Label htmlFor="paste-skip-bad" className="font-normal">
                        Lewati {bad.length} baris yang bermasalah
                    </Label>
                </div>
            )}
            {reason && (
                <p className="text-sm text-muted-foreground" id="paste-reason">
                    {reason}
                </p>
            )}

            <DialogFooter>
                <Button type="button" variant="outline" className="min-h-11 md:min-h-9" onClick={onClose}>
                    Batal
                </Button>
                <Button
                    type="button"
                    className="min-h-11 md:min-h-9"
                    disabled={blocked}
                    aria-describedby={reason ? 'paste-reason' : undefined}
                    data-action="A-PRJ-05"
                    onClick={() => onInsert(good)}
                >
                    Tambahkan {good.length} baris
                </Button>
            </DialogFooter>
        </>
    );
}
