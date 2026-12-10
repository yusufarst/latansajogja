import { Link } from '@inertiajs/react';
import { CircleAlert, CircleCheck } from 'lucide-react';
import { useState } from 'react';
import { reopenProject } from '@/components/projects/lifecycle-dialogs';
import type { LifecycleDialog } from '@/components/projects/lifecycle-dialogs';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { actions } from '@/lib/actions';
import { formatDateTime } from '@/lib/format';
import type { CompletionCheck, CompletionView, ProjectAvailability, ProjectDetail } from '@/types/project';

/** A check is a symbol and a word, never colour alone (docs/04-UI-UX.md §8.4). */
function CheckRow({ check }: { check: CompletionCheck }) {
    const Icon = check.ok ? CircleCheck : CircleAlert;

    return (
        <li className="flex items-start gap-3 py-3" data-test={`check-${check.key}`} data-ok={check.ok}>
            <Icon
                className={check.ok ? 'mt-0.5 size-5 shrink-0 text-success' : 'mt-0.5 size-5 shrink-0 text-warning'}
                aria-hidden="true"
            />
            <span className="grid min-w-0 flex-1 gap-0.5">
                <span className="font-medium break-words">{check.label}</span>
                {check.detail && <span className="text-sm break-words text-muted-foreground">{check.detail}</span>}
            </span>
            <span className="shrink-0 text-sm text-muted-foreground">{check.ok ? 'Terpenuhi' : 'Belum'}</span>
        </li>
    );
}

/**
 * S-27 Selesai (A-PRJ-09 to A-PRJ-12, docs/05-FLOWS.md): the BR-90 checks of a running project with *Selesaikan proyek*
 * (enabled only when every check passes), *Selesaikan dengan catatan* (the Owner, when a check fails) and, once the
 * project ended, how it ended with *Buka kembali proyek* for the Owner. The server recomputes every check under the
 * project lock, so the page only reports; it never decides.
 */
export function CompletionStage({
    label,
    project,
    view,
    availability,
    onAction,
}: {
    label: string;
    project: ProjectDetail;
    view: CompletionView;
    availability: ProjectAvailability;
    onAction: (dialog: LifecycleDialog) => void;
}) {
    const [reopening, setReopening] = useState(false);
    const complete = availability['A-PRJ-09'];
    const note = availability['A-PRJ-10'];
    const reopen = availability['A-PRJ-11'];
    const ended = view.ended;
    const failing = (view.checks ?? []).filter((check) => !check.ok).length;

    return (
        <section aria-labelledby="completion-heading" className="grid gap-4" data-test="completion-stage">
            <h2 id="completion-heading" className="text-lg font-semibold">
                {label}
            </h2>

            {view.status === 'active' && view.checks && (
                <>
                    <p className="text-sm text-muted-foreground" data-test="completion-summary" role="status">
                        {view.passes
                            ? 'Semua cek sudah terpenuhi. Proyek siap diselesaikan.'
                            : `${failing} dari ${view.checks.length} cek belum terpenuhi. Proyek bisa diselesaikan setelah semuanya terpenuhi.`}
                    </p>
                    <ul className="divide-y divide-border border-y border-border" aria-label="Cek penyelesaian">
                        {view.checks.map((check) => (
                            <CheckRow key={check.key} check={check} />
                        ))}
                    </ul>
                    {(complete.visible || note.visible) && (
                        <div className="grid gap-2" data-test="completion-actions">
                            <div className="flex flex-wrap items-center gap-2">
                                {complete.visible && (
                                    <Button
                                        type="button"
                                        className="min-h-11 md:min-h-9"
                                        disabled={!complete.enabled}
                                        data-action="A-PRJ-09"
                                        data-test="complete-project"
                                        onClick={() => onAction('complete')}
                                    >
                                        {actions['A-PRJ-09'].label}
                                    </Button>
                                )}
                                {note.visible && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="min-h-11 md:min-h-9"
                                        disabled={!note.enabled}
                                        data-action="A-PRJ-10"
                                        data-test="complete-with-note"
                                        onClick={() => onAction('complete-note')}
                                    >
                                        {actions['A-PRJ-10'].label}
                                    </Button>
                                )}
                            </div>
                            {complete.visible && !complete.enabled && complete.reason && (
                                <p className="text-sm text-muted-foreground" data-test="complete-reason">
                                    {complete.reason}
                                </p>
                            )}
                        </div>
                    )}
                </>
            )}

            {view.status === 'quotation' && (
                <p className="text-sm text-muted-foreground" data-test="completion-quotation">
                    Proyek masih berstatus Penawaran. Cek penyelesaian muncul setelah proyek berjalan.
                </p>
            )}

            {ended && (view.status === 'completed' || view.status === 'completed_with_note') && (
                <div className="grid gap-3" data-test="completion-ended">
                    <p>
                        <span className="font-medium">
                            {view.status === 'completed' ? 'Selesai' : 'Selesai dengan catatan'}
                        </span>
                        {ended.at && <> · {formatDateTime(ended.at)}</>}
                        {ended.by && <> · oleh {ended.by}</>}
                    </p>
                    {ended.note && (
                        <div className="grid gap-1" data-test="completion-note">
                            <h3 className="text-sm font-medium text-muted-foreground">Catatan</h3>
                            <p className="break-words whitespace-pre-line">{ended.note}</p>
                        </div>
                    )}
                    {ended.failed_checks.length > 0 && (
                        <div className="grid gap-1" data-test="completion-failed-checks">
                            <h3 className="text-sm font-medium text-muted-foreground">
                                Cek yang belum terpenuhi saat itu
                            </h3>
                            <ul className="grid gap-1 text-sm">
                                {ended.failed_checks.map((check) => (
                                    <li key={check.label} className="break-words">
                                        <span className="font-medium">{check.label}</span>
                                        {check.detail && (
                                            <span className="text-muted-foreground"> · {check.detail}</span>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                    {reopen.visible && (
                        <div>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 md:min-h-9"
                                disabled={!reopen.enabled || reopening}
                                data-action="A-PRJ-11"
                                data-test="reopen-project"
                                onClick={() =>
                                    reopenProject(project, {
                                        onStart: () => setReopening(true),
                                        onFinish: () => setReopening(false),
                                    })
                                }
                            >
                                {reopening && <Spinner />}
                                {reopening ? 'Memproses…' : actions['A-PRJ-11'].label}
                            </Button>
                        </div>
                    )}
                </div>
            )}

            {ended && view.status === 'cancelled' && (
                <div className="grid gap-3" data-test="completion-ended">
                    <p>
                        <span className="font-medium">Batal</span>
                        {ended.at && <> · {formatDateTime(ended.at)}</>}
                        {ended.by && <> · oleh {ended.by}</>}
                    </p>
                    {ended.cancel_reason && (
                        <div className="grid gap-1" data-test="cancel-reason">
                            <h3 className="text-sm font-medium text-muted-foreground">Alasan</h3>
                            <p className="break-words whitespace-pre-line">{ended.cancel_reason}</p>
                        </div>
                    )}
                    <p className="text-sm text-muted-foreground">
                        Dokumen final tetap tersimpan sebagai riwayat. Untuk melanjutkan pekerjaan, buat proyek baru
                        dari menu Lainnya › {actions['A-PRJ-02'].label}, atau lihat{' '}
                        <Link
                            href={`/projects/${project.id}/activity`}
                            className="underline-offset-4 hover:underline focus-visible:underline"
                        >
                            Riwayat
                        </Link>
                        .
                    </p>
                </div>
            )}
        </section>
    );
}
