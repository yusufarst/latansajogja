import { router } from '@inertiajs/react';
import { useState } from 'react';
import ProjectCancellationController from '@/actions/App/Http/Controllers/ProjectCancellationController';
import ProjectCompletionController from '@/actions/App/Http/Controllers/ProjectCompletionController';
import ProjectReopenController from '@/actions/App/Http/Controllers/ProjectReopenController';
import { ConfirmDialog } from '@/components/companies/confirm-dialog';
import { ReasonDialog } from '@/components/documents/reason-dialog';
import { actions } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import type { CompletionCheck, ProjectDetail } from '@/types/project';

/** The dialogs of the project's end: complete (A-PRJ-09), complete with a note (A-PRJ-10) and cancel (A-PRJ-12). */
export type LifecycleDialog = 'complete' | 'complete-note' | 'cancel';

/** A-PRJ-11 *Buka kembali proyek*: no confirmation (the contract says none); the Owner's reopening is logged. */
export function reopenProject(
    project: Pick<ProjectDetail, 'id'>,
    handlers: { onStart: () => void; onFinish: () => void },
) {
    router.post(ProjectReopenController.url(project.id), {}, { preserveScroll: true, ...handlers });
}

/**
 * The confirmations of the project lifecycle with the contract's texts and buttons. The server recomputes the checks under
 * the project lock, so a refusal (a check failed meanwhile, a payment appeared) is shown inside the open dialog.
 */
export function LifecycleDialogs({
    project,
    dialog,
    checks,
    onClose,
}: {
    project: Pick<ProjectDetail, 'id' | 'number'>;
    dialog: LifecycleDialog | null;
    /** The checks of a running project; the failing ones are the `{daftar}` of A-PRJ-10. */
    checks: CompletionCheck[] | null;
    onClose: () => void;
}) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();
    const failing = (checks ?? [])
        .filter((check) => !check.ok)
        .map((check) => check.name)
        .join(', ');

    const close = () => {
        setError(undefined);
        onClose();
    };

    const send = (url: string, data: Record<string, string>) =>
        router.post(url, data, {
            preserveScroll: true,
            onStart: () => {
                setBusy(true);
                setError(undefined);
            },
            onFinish: () => setBusy(false),
            onSuccess: (page) => {
                if (page.flash?.toast?.type !== 'error') {
                    close();
                }
            },
            onError: (errors) => setError(errors.reason ?? errors.project ?? Object.values(errors)[0]),
        });

    return (
        <>
            {dialog === 'complete' && (
                <ConfirmDialog
                    action="A-PRJ-09"
                    text={fillCopy(actions['A-PRJ-09'].confirmation.text, { nomor: project.number })}
                    open
                    busy={busy}
                    error={error}
                    onCancel={() => !busy && close()}
                    onConfirm={() => send(ProjectCompletionController.store.url(project.id), {})}
                />
            )}
            {dialog === 'complete-note' && (
                <ReasonDialog
                    action="A-PRJ-10"
                    text={fillCopy(actions['A-PRJ-10'].confirmation.text, { nomor: project.number, daftar: failing })}
                    open
                    busy={busy}
                    error={error}
                    onCancel={() => !busy && close()}
                    onConfirm={(reason) => send(ProjectCompletionController.override.url(project.id), { reason })}
                />
            )}
            {dialog === 'cancel' && (
                <ReasonDialog
                    action="A-PRJ-12"
                    text={fillCopy(actions['A-PRJ-12'].confirmation.text, { nomor: project.number })}
                    open
                    busy={busy}
                    destructive
                    error={error}
                    onCancel={() => !busy && close()}
                    onConfirm={(reason) => send(ProjectCancellationController.url(project.id), { reason })}
                />
            )}
        </>
    );
}
