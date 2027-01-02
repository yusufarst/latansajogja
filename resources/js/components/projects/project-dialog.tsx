import { useForm, usePage, router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import ProjectController from '@/actions/App/Http/Controllers/ProjectController';
import ProjectDuplicateController from '@/actions/App/Http/Controllers/ProjectDuplicateController';
import { SelectField, TextField } from '@/components/companies/fields';
import { ClientPicker } from '@/components/projects/client-picker';
import type { PickedClient } from '@/components/projects/client-picker';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { sheetClass } from '@/components/users/sheet-class';
import { actions } from '@/lib/actions';
import { loadClient } from '@/lib/client-api';
import type { ClientDetailJson } from '@/lib/client-api';
import { formKeyDown } from '@/lib/forms';
import { ProjectLines, projectSubtotal } from './project-lines';
import { ProjectCheck, ProjectSteps } from './project-steps';
import { allIssues, emptyRow, toPayloadItems } from '@/lib/item-grid';
import type { GridRow } from '@/lib/item-grid';
import { newUuid } from '@/lib/uuid';
import type { ProjectDetail } from '@/types/project';
import { projectChannels } from '@/types/project';

export type ProjectDialogMode = 'create' | 'duplicate' | 'edit';

const ACTION = { create: 'A-PRJ-01', duplicate: 'A-PRJ-02', edit: 'A-PRJ-03' } as const;

const DESCRIPTION: Record<ProjectDialogMode, string> = {
    create: 'Isi PT/CV, klien, dan nama pekerjaan. Barang dan harga diisi di langkah berikutnya.',
    duplicate:
        'Salinan membawa klien, unit, PIC, saluran, barang, dan data proyek. Dokumen, pengiriman, tagihan, dan pembayaran tidak ikut disalin.',
    edit: 'Ubah data proyek. Barang dan harga tidak berubah dari sini.',
};

/**
 * S-21 *Proyek baru* (A-PRJ-01), reused for *Duplikat proyek* (A-PRJ-02: PT/CV and title only) and *Ubah data proyek*
 * (A-PRJ-03: every field and the version). The `client_uuid` is made when the dialog opens and kept until the outcome
 * is known, so a double submit creates one project.
 */
export function ProjectDialog({
    open,
    onOpenChange,
    mode,
    project,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    mode: ProjectDialogMode;
    project?: ProjectDetail;
}) {
    if (mode === 'create') return null;
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent placement="center" className={sheetClass} data-test="project-dialog" data-mode={mode}>
                {open && <ProjectForm mode={mode} project={project} onClose={() => onOpenChange(false)} />}
            </DialogContent>
        </Dialog>
    );
}

export function ProjectForm({
    mode,
    project,
    onClose,
}: {
    mode: ProjectDialogMode;
    project?: ProjectDetail;
    onClose: () => void;
}) {
    const { companies: scoped, auth, companyFilter } = usePage().props;
    // BR-05: a deactivated company starts no new project (create or duplicate); an existing project keeps its company.
    const companies = scoped.filter((c) => c.is_active !== false || (mode === 'edit' && c.id === project?.company.id));
    const action = ACTION[mode];
    const canCreateClient = auth.capabilities.includes('masterdata.manage');
    const [clientUuid] = useState(newUuid);
    const creating = mode === 'create';
    const projectForm = useRef<HTMLFormElement>(null);
    const [destination, setDestination] = useState<{ step: number } | null>(null);
    const current = destination?.step ?? 0;
    const [lines, setLines] = useState<GridRow[]>(() => (creating ? [emptyRow(newUuid())] : []));
    const [validate, setValidate] = useState(false);
    const [client, setClient] = useState<PickedClient | null>(mode === 'create' ? null : (project?.client ?? null));
    const [detail, setDetail] = useState<ClientDetailJson | null>(null);

    const defaultCompany =
        companies.find((c) => c.id === companyFilter) ?? (companies.length === 1 ? companies[0] : undefined);
    const taxes: Record<string, string> = {
        '': 'Mengikuti perusahaan',
        none: 'Tanpa PPN',
        exclusive: 'Belum termasuk PPN',
        inclusive: 'Sudah termasuk PPN',
    };
    const form = useForm({
        company_id: project ? String(project.company.id) : defaultCompany ? String(defaultCompany.id) : '',
        tax_mode: '',
        client_unit_id: project?.unit ? String(project.unit.id) : '',
        client_contact_id: project?.contact ? String(project.contact.id) : '',
        title: project?.title ?? '',
        channel: project?.channel ?? 'reguler',
    });
    const errors: Partial<Record<string, string>> = form.errors;
    const full = mode !== 'duplicate';
    // BR-10, JOGJA-DEF-009 and JOGJA-GAP-014: recorded facts fix the company; a final document also fixes client and unit.
    const companyLocked = mode === 'edit' && project?.company_locked === true;
    const clientLock = mode === 'edit' ? (project?.client_lock_reason ?? null) : null;

    // The units and contacts of the chosen client for *Unit* and *PIC*.
    const clientId = client?.id ?? null;
    useEffect(() => {
        if (!full || clientId === null) {
            return;
        }
        const controller = new AbortController();
        void loadClient(clientId, controller.signal).then((outcome) => {
            if (!controller.signal.aborted && outcome.ok) {
                setDetail(outcome.data);
            }
        });

        return () => controller.abort();
    }, [clientId, full]);

    const units = useMemo(() => {
        const list = detail && detail.id === clientId ? [...detail.units] : [];
        // The project's own unit may have been deactivated since: it stays selectable.
        if (project?.unit && clientId === project.client.id && !list.some((u) => u.id === project.unit?.id)) {
            list.push(project.unit);
        }

        return list;
    }, [detail, clientId, project]);
    const contacts = useMemo(() => {
        const list = detail && detail.id === clientId ? [...detail.contacts] : [];
        if (project?.contact && clientId === project.client.id && !list.some((c) => c.id === project.contact?.id)) {
            list.push({ ...project.contact, client_unit_id: null });
        }
        const unit = Number(form.data.client_unit_id);

        return unit > 0 ? list.filter((c) => c.client_unit_id === null || c.client_unit_id === unit) : list;
    }, [detail, clientId, project, form.data.client_unit_id]);

    const ready = form.data.company_id !== '' && form.data.title.trim() !== '' && (!full || client !== null);

    form.transform((data) => ({
        company_id: Number(data.company_id),
        title: data.title.trim(),
        ...(mode === 'duplicate'
            ? { client_uuid: clientUuid }
            : {
                  client_id: client?.id ?? null,
                  client_unit_id: data.client_unit_id === '' ? null : Number(data.client_unit_id),
                  client_contact_id: data.client_contact_id === '' ? null : Number(data.client_contact_id),
                  channel: data.channel,
                  ...(mode === 'create'
                      ? {
                            client_uuid: clientUuid,
                            items: toPayloadItems(lines),
                            ...(data.tax_mode ? { tax_mode: data.tax_mode } : {}),
                        }
                      : { version: project?.version }),
              }),
    }));

    // Protect unsaved input on ordinary Inertia navigation, even through the sidebar.
    const dirty =
        creating && !form.processing && (form.isDirty || !!client || lines.some((line) => !!line.name.trim()));
    useEffect(() => {
        if (!dirty) return;
        const leaving = (event: BeforeUnloadEvent) => {
            event.preventDefault();
            event.returnValue = true;
        };
        const stop = router.on('before', (event) => {
            const visit = event.detail.visit;
            if (visit.method !== 'get' || visit.only.length || visit.prefetch) return;
            return window.confirm('Tinggalkan proyek? Isian yang belum disimpan akan hilang.');
        });
        window.addEventListener('beforeunload', leaving);
        return () => {
            stop();
            window.removeEventListener('beforeunload', leaving);
        };
    }, [dirty]);
    // Focus the current heading before the next keystroke can repeat a submit.
    useLayoutEffect(() => {
        if (!projectForm.current) return;
        const root = projectForm.current;
        const invalid = root.querySelector<HTMLElement>('[aria-invalid="true"]');
        if (invalid) {
            invalid.focus();
            return;
        }
        const body = root.querySelector<HTMLElement>('.stp-b');
        if (body) body.scrollTop = 0;
        root.querySelector<HTMLElement>('#project-step-title')?.focus({ preventScroll: true });
    }, [destination]);

    function move(step: number) {
        setDestination({ step });
    }

    function go(step: number) {
        if (form.processing) return;
        if (step > current) {
            if (!ready) {
                const field =
                    form.data.company_id === ''
                        ? '#project-company'
                        : !client
                          ? 'input[type="search"],input[role="combobox"],input[id$="-search"]'
                          : '#project-title';
                document.querySelector('[data-test="project-form"]')?.querySelector<HTMLElement>(field)?.focus();
                return;
            }
            if (current === 0) {
                move(1);
                return;
            }
            if (Object.keys(allIssues(lines)).length || projectSubtotal(lines) === null) {
                setValidate(true);
                move(current);
                return;
            }
        }
        if (step >= 0) move(step);
    }
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!ready || form.processing) {
            return;
        }
        if (creating && current < 2) {
            go(current + 1);
            return;
        }
        const options = {
            preserveScroll: !creating,
            onError: (fields: Record<string, string>) => {
                if (!creating) return;
                if (Object.keys(fields).some((key) => key === 'items' || key.startsWith('items.'))) {
                    setValidate(true);
                    move(1);
                } else move(0);
            },
            onSuccess: (page: { flash?: { toast?: { type?: string } } }) => {
                // A stale version comes back as an error toast on the same page: the input stays to be re-applied.
                if (!creating && page.flash?.toast?.type !== 'error') {
                    onClose();
                }
            },
        };
        if (mode === 'create') {
            form.post(ProjectController.store.url(), options);
        } else if (mode === 'duplicate' && project) {
            form.post(ProjectDuplicateController.url(project.id), options);
        } else if (project) {
            form.patch(ProjectController.update.url(project.id), options);
        }
    };

    const hintId = 'project-dialog-hint';

    const basics = (
        <>
            <TextField
                id="project-title"
                label="Nama proyek"
                value={form.data.title}
                onValueChange={(value) => form.setData('title', value)}
                error={errors.title}
                maxLength={200}
                autoComplete="off"
                required
            />

            <div className="native-company-fields">
                <SelectField
                    id="project-company"
                    label="Perusahaan"
                    value={form.data.company_id}
                    onValueChange={(value) => form.setData('company_id', value)}
                    options={companies.map((c) => ({ value: String(c.id), label: `${c.code} · ${c.legal_name}` }))}
                    error={errors.company_id}
                    disabled={companyLocked}
                    hint={companyLocked ? actions['A-PRJ-03'].disabled_reason : undefined}
                    placeholder="Pilih perusahaan"
                />

                {full && (
                    <ClientPicker
                        value={client}
                        onChange={(next) => {
                            setClient(next);
                            setDetail(null);
                            form.setData((data) => ({ ...data, client_unit_id: '', client_contact_id: '' }));
                            form.clearErrors();
                        }}
                        error={errors.client_id}
                        canCreate={canCreateClient}
                        disabled={clientLock !== null}
                        hint={clientLock ?? undefined}
                    />
                )}
            </div>
            <div className="native-company-fields">
                {full && (
                    <SelectField
                        id="project-unit"
                        label="Unit (opsional)"
                        value={form.data.client_unit_id}
                        onValueChange={(value) => form.setData('client_unit_id', value)}
                        options={units.map((u) => ({ value: String(u.id), label: u.name }))}
                        emptyLabel="Tanpa unit"
                        error={errors.client_unit_id}
                        disabled={clientLock !== null || !units.length}
                        hint={clientLock ?? undefined}
                    />
                )}

                {full && (
                    <SelectField
                        id="project-contact"
                        label="Narahubung (opsional)"
                        value={form.data.client_contact_id}
                        onValueChange={(value) => form.setData('client_contact_id', value)}
                        options={contacts.map((c) => ({
                            value: String(c.id),
                            label: c.position ? `${c.name} · ${c.position}` : c.name,
                        }))}
                        emptyLabel="Tanpa narahubung"
                        disabled={!contacts.length}
                        error={errors.client_contact_id}
                    />
                )}
            </div>
            {full && (
                <div className="native-company-fields">
                    <SelectField
                        id="project-channel"
                        label="Kanal"
                        value={form.data.channel}
                        onValueChange={(value) => form.setData('channel', value as 'reguler' | 'siplah')}
                        options={Object.entries(projectChannels).map(([value, label]) => ({ value, label }))}
                        error={errors.channel}
                    />
                    {creating && (
                        <SelectField
                            id="project-tax"
                            label="Pajak"
                            value={form.data.tax_mode}
                            onValueChange={(value) => form.setData('tax_mode', value)}
                            options={Object.entries(taxes)
                                .filter(([value]) => !!value)
                                .map(([value, label]) => ({ value, label }))}
                            emptyLabel={taxes['']}
                            error={errors.tax_mode}
                        />
                    )}
                </div>
            )}
            {!ready && (
                <p id={hintId} className="sr-only">
                    {full ? 'Isi PT/CV, klien, dan nama pekerjaan dulu.' : 'Isi PT/CV dan nama pekerjaan dulu.'}
                </p>
            )}
            {errors.version && <p className="text-sm text-destructive">{errors.version}</p>}
        </>
    );
    if (creating) {
        const company = companies.find((c) => String(c.id) === form.data.company_id);
        return (
            <form
                onSubmit={submit}
                onKeyDown={formKeyDown}
                ref={projectForm}
                className="native-project-form stp-pg"
                data-test="project-form"
                noValidate
            >
                <p className="sr">{DESCRIPTION.create}</p>
                <ProjectSteps
                    current={current}
                    go={go}
                    disabled={form.processing}
                    footer={
                        <>
                            <button
                                type="button"
                                className="btn"
                                disabled={form.processing}
                                onClick={() => (current ? go(current - 1) : onClose())}
                            >
                                {current ? 'Kembali' : 'Batal'}
                            </button>
                            <span className="stp-e" />
                            <button
                                type="submit"
                                className="btn btn-p"
                                disabled={!ready || form.processing}
                                aria-describedby={ready ? undefined : hintId}
                                data-action={current === 2 ? action : undefined}
                            >
                                {form.processing ? (
                                    <>
                                        <Spinner /> Memproses…
                                    </>
                                ) : current === 2 ? (
                                    'Buat proyek'
                                ) : (
                                    'Lanjutkan'
                                )}
                            </button>
                        </>
                    }
                >
                    {current === 0 ? (
                        <div className="wizard-basics">{basics}</div>
                    ) : current === 1 ? (
                        <ProjectLines
                            rows={lines}
                            setRows={(values) => {
                                setLines(values);
                                form.clearErrors();
                            }}
                            validate={validate}
                            errors={errors}
                        />
                    ) : (
                        <ProjectCheck
                            go={go}
                            disabled={form.processing}
                            rows={lines}
                            details={[
                                ['Nama proyek', form.data.title.trim()],
                                ['Perusahaan', company?.legal_name],
                                ['Klien', client?.name],
                                ['Unit', units.find((u) => String(u.id) === form.data.client_unit_id)?.name],
                                [
                                    'Narahubung',
                                    contacts.find((c) => String(c.id) === form.data.client_contact_id)?.name,
                                ],
                                ['Kanal', projectChannels[form.data.channel]],
                                ['Pajak', taxes[form.data.tax_mode]],
                            ]}
                        />
                    )}
                </ProjectSteps>
            </form>
        );
    }
    return (
        <form
            onSubmit={submit}
            onKeyDown={formKeyDown}
            className="native-project-form"
            data-test="project-form"
            noValidate
        >
            <DialogHeader>
                <DialogTitle>{actions[action].label}</DialogTitle>
                <DialogDescription>
                    {mode === 'duplicate' && project
                        ? `Dari ${project.number}. ${DESCRIPTION.duplicate}`
                        : DESCRIPTION[mode]}
                </DialogDescription>
            </DialogHeader>

            {basics}
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 md:min-h-9"
                    onClick={onClose}
                    disabled={form.processing}
                >
                    Batal
                </Button>
                <Button
                    type="submit"
                    className="min-h-11 md:min-h-9"
                    disabled={!ready || form.processing}
                    aria-describedby={ready ? undefined : hintId}
                    data-action={action}
                >
                    {form.processing && <Spinner />}
                    {form.processing ? 'Memproses…' : actions[action].label}
                </Button>
            </DialogFooter>
        </form>
    );
}
