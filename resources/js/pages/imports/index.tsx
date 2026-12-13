import { router, useForm } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ConfirmDialog } from '@/components/companies/confirm-dialog';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import { formatDateTime } from '@/lib/format';
import { apply, preview as previewRoute, template } from '@/routes/imports';
import { cn } from '@/lib/utils';

type Kinds = Record<string, string>;
type RowStatus = 'new' | 'updated' | 'error';
type PreviewRow = { row: number; status: RowStatus; name: string; code: string | null; reasons: string[] };
type Preview = {
    token: string;
    kind: string;
    kind_label: string;
    counts: { created: number; updated: number; errors: number };
    rows: PreviewRow[];
    expires_at: string;
    applied: boolean;
    result: { created: number; updated: number; skipped: number } | null;
};
type Availability = { visible: boolean; enabled: boolean; reason: string | null };

const STATUS: Record<RowStatus, { label: string; variant: 'default' | 'secondary' | 'destructive' }> = {
    new: { label: 'Baru', variant: 'default' },
    updated: { label: 'Diperbarui', variant: 'secondary' },
    error: { label: 'Galat', variant: 'destructive' },
};

/**
 * S-54 Impor data (A-IMP-01…A-IMP-03; docs/05-FLOWS.md §5.6): download the template of a kind, upload the filled file, read the
 * preview with its error rows, then apply. A desktop task. Nothing is written until *Terapkan impor* is confirmed.
 */
export default function ImportsIndex({
    kinds,
    preview,
    expired,
    limits,
    availability,
}: {
    kinds: Kinds;
    preview: Preview | null;
    expired: boolean;
    limits: { bytes: number; rows: number };
    availability: { 'A-IMP-03': Availability };
}) {
    const form = useForm<{ kind: string; file: File | null }>({ kind: preview?.kind ?? 'clients', file: null });
    const [inputKey, setInputKey] = useState(0);
    const [confirming, setConfirming] = useState(false);
    const [applying, setApplying] = useState(false);
    const [applyError, setApplyError] = useState<string | undefined>();
    const [onlyErrors, setOnlyErrors] = useState(false);

    const errors: Partial<Record<string, string>> = form.errors;
    const refusal = errors.file ?? errors.kind ?? (expired ? actions['A-IMP-03'].failure : null);
    const megabytes = Math.round(limits.bytes / (1024 * 1024));

    const choose = (kind: string) => {
        form.setData('kind', kind);
        form.clearErrors();
    };

    const upload = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(previewRoute.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setInputKey((key) => key + 1);
                form.setData('file', null);
            },
        });
    };

    const confirm = () => {
        if (!preview) {
            return;
        }
        router.post(
            apply.url({ token: preview.token }),
            {},
            {
                preserveScroll: true,
                onStart: () => {
                    setApplying(true);
                    setApplyError(undefined);
                },
                onSuccess: () => setConfirming(false),
                onError: (failed) => setApplyError(failed.token),
                onFinish: () => setApplying(false),
            },
        );
    };

    const applyState = availability['A-IMP-03'];
    const rows = preview ? (onlyErrors ? preview.rows.filter((row) => row.status === 'error') : preview.rows) : [];

    return (
        <AppLayout title="Impor data" context="Data">
            <div className="grid gap-8" data-test="imports-page">
                <section className="grid gap-4 md:max-w-2xl" aria-labelledby="import-step-1">
                    <h2 id="import-step-1" className="text-base font-semibold">
                        1. Pilih jenis data dan unduh templatenya
                    </h2>
                    <div role="group" aria-label="Jenis data" className="flex flex-wrap gap-2">
                        {Object.entries(kinds).map(([value, label]) => (
                            <Button
                                key={value}
                                type="button"
                                variant={form.data.kind === value ? 'default' : 'outline'}
                                aria-pressed={form.data.kind === value}
                                className="min-h-11 md:min-h-9"
                                data-test={`import-kind-${value}`}
                                onClick={() => choose(value)}
                            >
                                {label}
                            </Button>
                        ))}
                    </div>
                    <p>
                        <Button asChild variant="outline" className="min-h-11 md:min-h-9">
                            <a href={template.url({ kind: form.data.kind })} data-test="import-template">
                                <Download aria-hidden="true" />
                                {actions['A-IMP-01'].label}
                            </a>
                        </Button>
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Isi lembar <em>Data</em> di Excel (baris contoh dihapus dulu); lembar <em>Petunjuk</em>{' '}
                        menjelaskan setiap kolom. Data yang sudah ada dicocokkan lewat kode barang, atau lewat nama. Sel
                        kosong tidak mengubah data yang sudah ada, dan impor tidak pernah menghapus data.
                    </p>
                </section>

                <form onSubmit={upload} className="grid gap-4 md:max-w-2xl" aria-labelledby="import-step-2">
                    <h2 id="import-step-2" className="text-base font-semibold">
                        2. Unggah file dan periksa
                    </h2>
                    <div className="grid content-start gap-2">
                        <Label htmlFor="import-file">File Excel (.xlsx)</Label>
                        <Input
                            key={inputKey}
                            id="import-file"
                            type="file"
                            accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                            className="h-11 py-2 md:h-9 md:py-1"
                            data-test="import-file"
                            aria-describedby="import-file-hint"
                            onChange={(event) => form.setData('file', event.target.files?.[0] ?? null)}
                        />
                        <p id="import-file-hint" className="text-sm text-muted-foreground">
                            Buku Kerja Excel tanpa makro, maksimal {megabytes} MB dan{' '}
                            {limits.rows.toLocaleString('id-ID')} baris. Hanya lembar pertama yang dibaca.
                        </p>
                    </div>
                    {refusal && (
                        <Alert variant="destructive" data-test="import-error">
                            <AlertDescription>{refusal}</AlertDescription>
                        </Alert>
                    )}
                    <div>
                        <Button
                            type="submit"
                            className="min-h-11 md:min-h-9"
                            data-test="import-submit"
                            disabled={form.processing || form.data.file === null}
                        >
                            {form.processing && <Spinner />}
                            {form.processing ? 'Memeriksa…' : actions['A-IMP-02'].label}
                        </Button>
                    </div>
                </form>

                {preview && (
                    <section
                        className="grid gap-4"
                        aria-labelledby="import-step-3"
                        data-test="import-preview"
                        data-kind={preview.kind}
                        data-token={preview.token}
                    >
                        <h2 id="import-step-3" className="text-base font-semibold">
                            3. Pratinjau {preview.kind_label}
                        </h2>

                        {preview.result && (
                            <Alert
                                data-test="import-result"
                                data-created={preview.result.created}
                                data-updated={preview.result.updated}
                                data-skipped={preview.result.skipped}
                            >
                                <AlertDescription>
                                    {fillCopy(actions['A-IMP-03'].success ?? '', {
                                        a: preview.result.created,
                                        b: preview.result.updated,
                                    })}
                                    {preview.result.skipped > 0 &&
                                        ` ${preview.result.skipped.toLocaleString('id-ID')} baris dilewati.`}
                                </AlertDescription>
                            </Alert>
                        )}

                        <dl className="flex flex-wrap gap-x-8 gap-y-2">
                            <Count label="Baru" value={preview.counts.created} test="preview-count-created" />
                            <Count label="Diperbarui" value={preview.counts.updated} test="preview-count-updated" />
                            <Count label="Galat" value={preview.counts.errors} test="preview-count-errors" />
                        </dl>
                        {!preview.applied && (
                            <p className="text-sm text-muted-foreground">
                                Belum ada yang disimpan. Pratinjau berlaku sampai {formatDateTime(preview.expires_at)}.
                            </p>
                        )}

                        {applyState.visible && (
                            <div className="grid justify-items-start gap-2">
                                <Button
                                    type="button"
                                    className="min-h-11 md:min-h-9"
                                    data-test="import-apply"
                                    disabled={!applyState.enabled}
                                    aria-describedby={applyState.reason ? 'import-apply-reason' : undefined}
                                    onClick={() => {
                                        setApplyError(undefined);
                                        setConfirming(true);
                                    }}
                                >
                                    {actions['A-IMP-03'].label}
                                </Button>
                                {applyState.reason && (
                                    <p id="import-apply-reason" className="text-sm text-muted-foreground">
                                        {applyState.reason}
                                    </p>
                                )}
                            </div>
                        )}

                        {preview.counts.errors > 0 && (
                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    aria-pressed={onlyErrors}
                                    className={cn('min-h-11 md:min-h-9', onlyErrors && 'bg-accent')}
                                    onClick={() => setOnlyErrors((value) => !value)}
                                >
                                    {onlyErrors ? 'Tampilkan semua baris' : 'Hanya baris galat'}
                                </Button>
                            </div>
                        )}

                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="w-20">Baris</TableHead>
                                    <TableHead className="w-32">Status</TableHead>
                                    <TableHead>Nama</TableHead>
                                    <TableHead>Keterangan</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.map((row) => (
                                    <TableRow
                                        key={row.row}
                                        data-test="preview-row"
                                        data-row={row.row}
                                        data-status={row.status}
                                    >
                                        <TableCell className="tabular-nums">{row.row}</TableCell>
                                        <TableCell>
                                            <Badge variant={STATUS[row.status].variant}>
                                                {STATUS[row.status].label}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="whitespace-normal">
                                            <span className="break-words">{row.name || '—'}</span>
                                            {row.code && (
                                                <span className="block text-xs text-muted-foreground">{row.code}</span>
                                            )}
                                        </TableCell>
                                        <TableCell className="whitespace-normal">
                                            {row.reasons.length === 0 ? (
                                                <span className="text-muted-foreground">—</span>
                                            ) : (
                                                <ul className="grid gap-1">
                                                    {row.reasons.map((reason) => (
                                                        <li
                                                            key={reason}
                                                            data-test="row-reason"
                                                            className="text-destructive"
                                                        >
                                                            {reason}
                                                        </li>
                                                    ))}
                                                </ul>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </section>
                )}
            </div>

            {preview && (
                <ConfirmDialog
                    action="A-IMP-03"
                    text={fillCopy(actions['A-IMP-03'].confirmation?.text ?? '', {
                        a: preview.counts.created,
                        b: preview.counts.updated,
                        c: preview.counts.errors,
                    })}
                    open={confirming}
                    busy={applying}
                    error={applyError}
                    confirmTestId="import-apply-confirm"
                    onCancel={() => setConfirming(false)}
                    onConfirm={confirm}
                />
            )}
        </AppLayout>
    );
}

function Count({ label, value, test }: { label: string; value: number; test: string }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="text-2xl font-semibold tabular-nums" data-test={test}>
                {value}
            </dd>
        </div>
    );
}
