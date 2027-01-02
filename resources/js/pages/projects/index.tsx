import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { SelectField, TextField } from '@/components/companies/fields';
import { ListPagination } from '@/components/list/list-pagination';
import { ListError, ListSkeleton } from '@/components/list/list-states';
import type { Paged } from '@/components/list/types';
import { useListQuery } from '@/components/list/use-list-query';
import { Icon } from '@/components/native/icon';
import { SectionTabs } from '@/components/native/section-tabs';
import { ClientPicker } from '@/components/projects/client-picker';
import { NewProjectHost } from '@/components/projects/new-project-host';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { sheetClass } from '@/components/users/sheet-class';
import { useListSearch } from '@/hooks/use-list-search';
import { useListLoad } from '@/hooks/use-list-load';
import { openNewProject } from '@/hooks/use-new-project';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { listCompanySelectVisible } from '@/lib/company-filter';
import { formatDateCompact, formatRupiah } from '@/lib/format';
import { buildListQuery, rowNumber } from '@/lib/list-query';
import { canStartProject, newProjectBlockedReason } from '@/lib/navigation';
import { newUuid } from '@/lib/uuid';
import type { ProjectFilters, ProjectRow } from '@/types/project';

const defaults = { q: '', phase: 'semua', status: 'semua', company: '', client: '', sort: 'new', dari: '', sampai: '' };
type Props = {
    projects: Paged<ProjectRow>;
    filters: ProjectFilters;
    filterClient: { id: number; name: string } | null;
    statuses: Record<string, string>;
    phases: Record<string, string>;
    phaseCounts: Record<string, number>;
    canManage: boolean;
};
const sorts: Record<string, string> = { new: 'Diperbarui', title: 'Nama proyek', amount: 'Nilai terbesar' };

function ProjectActions({ project, pin, pressed }: { project: ProjectRow; pin: () => void; pressed: boolean }) {
    const action = project.next_action;
    const [uuid] = useState(newUuid);
    const [busy, setBusy] = useState(false);
    return (
        <div className="row">
            {action?.method === 'post' ? (
                <button
                    type="button"
                    className="btn btn-s btn-t"
                    disabled={busy}
                    data-action="A-DOC-02"
                    title={actions['A-DOC-02'].label.replace('{jenis dokumen}', action.data?.type ?? 'dokumen')}
                    onClick={() => {
                        if (busy) return;
                        setBusy(true);
                        router.post(
                            action.href,
                            { ...action.data, client_uuid: uuid },
                            { onFinish: () => setBusy(false) },
                        );
                    }}
                >
                    {busy ? 'Membuat…' : action.label}
                </button>
            ) : (
                <Link className="btn btn-s btn-t" href={action?.href ?? `/projects/${project.id}/documents`}>
                    {action?.label ?? 'Buka proyek'}
                </Link>
            )}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <button className="ib" type="button" aria-label={'Tindakan ' + project.title}>
                        <Icon name="more" />
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" sideOffset={6} collisionPadding={16}>
                    <DropdownMenuItem onSelect={pin}>
                        <Icon name="pin" small />
                        {pressed ? 'Lepas sematan' : 'Sematkan'}
                    </DropdownMenuItem>
                    {['documents', 'items', 'activity'].map((section, i) => (
                        <DropdownMenuItem key={section} asChild>
                            <Link href={`/projects/${project.id}/${section}`}>
                                {['Dokumen', 'Data proyek', 'Riwayat'][i]}
                            </Link>
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );
}

export default function ProjectsIndex(props: Props) {
    const { url } = usePage();
    if (new URL(url, 'http://local').searchParams.get('create') === '1') return <NewProjectHost />;
    return <Register {...props} />;
}

function Register({ projects, filters, filterClient, statuses, phases, phaseCounts, canManage }: Props) {
    const { auth, companies, companyFilter, workspace, pinnedProjects } = usePage().props;
    const pins = (pinnedProjects as { id: number }[] | undefined) ?? [];
    const current = {
        ...filters,
        company: filters.company ? String(filters.company) : '',
        client: filters.client ? String(filters.client) : '',
    };
    const { navigating, slow, failed, retry } = useListLoad();
    const query = useListQuery('/projects', current, defaults);
    const search = useListSearch(filters.q, (q) => query.setFilters({ q }));
    const [cards, setCards] = useState(false);
    const [filtering, setFiltering] = useState(false);
    const [draft, setDraft] = useState(current);
    const [customer, setCustomer] = useState(filterClient);
    const [pinBusy, setPinBusy] = useState(false);
    const canCreate = canManage && canStartProject(auth, companies);
    const blocked = canManage && !canCreate;
    const showCompany = listCompanySelectVisible(companies, companyFilter, filters.company);
    const tags: { label: string; patch: Partial<typeof defaults> }[] = [];
    if (current.client) tags.push({ label: filterClient?.name ?? 'Klien', patch: { client: '' } });
    if (current.company)
        tags.push({
            label: companies.find((c) => String(c.id) === current.company)?.code ?? 'Perusahaan',
            patch: { company: '' },
        });
    if (current.status !== 'semua') tags.push({ label: statuses[current.status], patch: { status: 'semua' } });
    if (current.sort !== 'new') tags.push({ label: sorts[current.sort], patch: { sort: 'new' } });
    if (current.dari || current.sampai)
        tags.push({
            label: [
                current.dari ? formatDateCompact(current.dari) : 'Awal',
                current.sampai ? formatDateCompact(current.sampai) : 'Sekarang',
            ].join(' – '),
            patch: { dari: '', sampai: '' },
        });
    const tabs = Object.entries(phases).map(([key, label]) => {
        const params = buildListQuery(current, defaults, { phase: key });
        const searchParams = new URLSearchParams(Object.entries(params).map(([k, v]) => [k, String(v)])).toString();
        return {
            key,
            label,
            active: key === filters.phase,
            count: phaseCounts[key],
            href: '/projects' + (searchParams ? '?' + searchParams : ''),
        };
    });
    const rows = projects.data.map((p, index) => {
        const pressed = pins.some((pin) => pin.id === p.id);
        const pin = () => {
            if (pinBusy) return;
            setPinBusy(true);
            router.reload({
                only: ['pinnedProjects', 'workspace'],
                headers: { 'X-Project-Pin': (pressed ? '-' : '+') + p.id },
                onFinish: () => setPinBusy(false),
            });
        };
        const href = workspace.recent.find((item) => item.id === p.id)?.href ?? `/projects/${p.id}/documents`;
        const click = (event: React.MouseEvent) => {
            if (
                event.target instanceof Element &&
                !event.target.closest('a,button,[role=menuitem]') &&
                !window.getSelection()?.toString()
            )
                router.visit(href);
        };
        const phase =
            p.phase === 'arsip'
                ? p.status === 'active' || p.status === 'quotation'
                    ? 'Lunas'
                    : p.status_label
                : phases[p.phase];
        const status = (
            <span
                className={
                    'st ' + (p.phase === 'tagih' ? 'warn' : ['kirim', 'serah'].includes(p.phase) ? 'info' : 'netral')
                }
            >
                {phase}
            </span>
        );
        const amount = <span className="amt num">{formatRupiah(p.value)}</span>;
        const next = <ProjectActions project={p} pin={pin} pressed={pressed} />;
        const sub = p.number + ' · ' + p.client.name;
        if (cards)
            return (
                <li className="rw" key={p.id} data-href={href} onClick={click}>
                    <Link href={href} className="grow" data-test="project-link">
                        <b>{p.title}</b>
                        <small>{sub}</small>
                    </Link>
                    {status}
                    {amount}
                    {next}
                </li>
            );
        return (
            <tr key={p.id} data-href={href} onClick={click}>
                <td className="no num">{rowNumber(projects.meta, index)}</td>
                <td className="head" data-l="Proyek" data-value="summary">
                    <Link className="nm" href={href} data-test="project-link">
                        {p.title}
                    </Link>
                    <span className="sub">{sub}</span>
                </td>
                <td className="pin-cell p2">
                    <button
                        className="ib ib-s"
                        type="button"
                        aria-label={pressed ? 'Lepas sematan' : 'Sematkan'}
                        aria-pressed={pressed}
                        onClick={pin}
                        disabled={pinBusy}
                    >
                        <Icon name="pin" small />
                    </button>
                </td>
                <td className="p2" data-l="Dokumen">
                    <span className="num">
                        {p.progress.done}/{p.progress.total}
                    </span>
                </td>
                <td className="stc" data-l="Tahap">
                    {status}
                </td>
                <td className="r" data-l="Nilai proyek">
                    {amount}
                </td>
                <td className="p2" data-l="Diperbarui">
                    <span className="num">{p.updated_at ? formatDateCompact(p.updated_at) : '–'}</span>
                </td>
                <td className="acts">{next}</td>
            </tr>
        );
    });
    return (
        <AppLayout
            plain
            title="Daftar proyek"
            topBar="wordmark"
            tabs={<SectionTabs title="Tahap proyek" test="project-phases" items={tabs} />}
            actions={
                canManage && (
                    <button
                        className="btn btn-p"
                        type="button"
                        data-test="add-project"
                        disabled={blocked}
                        aria-describedby={blocked ? 'projects-new-disabled-reason' : undefined}
                        onClick={openNewProject}
                    >
                        <Icon name="plus" />
                        Buat proyek
                    </button>
                )
            }
        >
            {blocked && (
                <div id="projects-new-disabled-reason" className="callout" data-test="new-project-blocked-reason">
                    {newProjectBlockedReason(auth)}
                    {auth.capabilities.includes('companies.manage') && (
                        <Link className="btn" href="/settings/companies" data-test="projects-create-company">
                            Buat perusahaan
                        </Link>
                    )}
                </div>
            )}
            <section className="card">
                <div className="bar project-bar">
                    <label className="find">
                        <Icon name="search" />
                        <input
                            type="search"
                            className="in"
                            aria-label="Cari nama, nomor, atau klien"
                            id="project-search"
                            placeholder="Cari"
                            value={search.text}
                            onChange={(e) => search.change(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') search.flush();
                            }}
                            autoComplete="off"
                        />
                    </label>
                    <button
                        className="btn flt-b"
                        type="button"
                        data-test="project-filters"
                        onClick={() => {
                            setDraft(current);
                            setCustomer(filterClient);
                            setFiltering(true);
                        }}
                    >
                        <Icon name="filter" />
                        Filter{tags.length ? ' (' + tags.length + ')' : ''}
                    </button>
                    <div className="push row">
                        <div className="segc" role="group" aria-label="Tampilan proyek">
                            {['Tabel', 'Daftar ringkas'].map((label, i) => (
                                <button
                                    type="button"
                                    key={label}
                                    aria-label={label}
                                    title={label}
                                    aria-pressed={cards === !!i}
                                    onClick={() => setCards(!!i)}
                                >
                                    <Icon name={i ? 'list-checks' : 'table'} />
                                </button>
                            ))}
                        </div>
                    </div>
                </div>
                {!!tags.length && (
                    <div className="row-w project-tags">
                        {tags.map((tag) => (
                            <button
                                key={Object.keys(tag.patch)[0]}
                                type="button"
                                className="btn btn-s btn-t"
                                aria-label={'Hapus ' + tag.label}
                                onClick={() => query.setFilters(tag.patch)}
                            >
                                <Icon name="x" small />
                                {tag.label}
                            </button>
                        ))}
                    </div>
                )}
                <div data-test="projects-list" id="records" aria-busy={navigating}>
                    {failed ? (
                        <ListError onRetry={retry} />
                    ) : slow ? (
                        <ListSkeleton />
                    ) : !rows.length ? (
                        <div className="empty">
                            <Icon name="search" />
                            <h2>Proyek tidak ditemukan</h2>
                            <p>Ubah pencarian atau filter.</p>
                            <button
                                className="btn"
                                type="button"
                                onClick={() => {
                                    search.cancel();
                                    query.setFilters(defaults);
                                }}
                            >
                                Hapus pencarian dan filter
                            </button>
                        </div>
                    ) : cards ? (
                        <ul className="rws short-projects">{rows}</ul>
                    ) : (
                        <div className="tw">
                            <table className="tb native-projects">
                                <caption className="sr">Daftar proyek</caption>
                                <thead>
                                    <tr>
                                        <th scope="col" className="no">
                                            No.
                                        </th>
                                        <th scope="col">Proyek</th>
                                        <th scope="col" className="p2" style={{ width: 40 }}>
                                            <span className="sr">Tindakan</span>
                                        </th>
                                        <th scope="col" className="p2" style={{ width: '10%' }}>
                                            Dokumen
                                        </th>
                                        <th scope="col" style={{ width: 122 }}>
                                            Tahap
                                        </th>
                                        <th scope="col" className="r" style={{ width: 156 }}>
                                            Nilai proyek
                                        </th>
                                        <th scope="col" style={{ width: 128 }} className="p2">
                                            Diperbarui
                                        </th>
                                        <th scope="col" className="acts" style={{ width: 180 }}>
                                            <span className="sr">Tindakan</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>{rows}</tbody>
                            </table>
                        </div>
                    )}
                    {!failed && !slow && projects.meta.last_page > 1 && (
                        <ListPagination meta={projects.meta} onPage={query.goToPage} />
                    )}
                </div>
            </section>
            <Dialog open={filtering} onOpenChange={setFiltering}>
                <DialogContent className={sheetClass}>
                    <DialogHeader>
                        <DialogTitle>Filter proyek</DialogTitle>
                        <DialogDescription className="sr-only">Batasi daftar lalu terapkan pilihan.</DialogDescription>
                    </DialogHeader>
                    <div className="stack">
                        <div>
                            <p className="flab">Klien</p>
                            <ClientPicker value={customer} canCreate={false} onChange={setCustomer} />
                        </div>
                        <SelectField
                            id="project-sort"
                            label="Urutkan"
                            value={draft.sort}
                            onValueChange={(sort) => setDraft({ ...draft, sort })}
                            options={Object.entries(sorts).map(([value, label]) => ({ value, label }))}
                        />
                        <div>
                            <p className="flab">Terakhir diperbarui</p>
                            <div className="grid grid-cols-2 gap-2">
                                <TextField
                                    id="project-from"
                                    type="date"
                                    label="Dari"
                                    value={draft.dari}
                                    onValueChange={(dari) => setDraft({ ...draft, dari })}
                                />
                                <TextField
                                    id="project-until"
                                    type="date"
                                    label="Sampai"
                                    min={draft.dari || undefined}
                                    value={draft.sampai}
                                    onValueChange={(sampai) => setDraft({ ...draft, sampai })}
                                />
                            </div>
                        </div>
                        <SelectField
                            id="project-filter-status"
                            label="Status"
                            value={draft.status}
                            onValueChange={(status) => setDraft({ ...draft, status })}
                            options={Object.entries(statuses).map(([value, label]) => ({ value, label }))}
                        />
                        {showCompany && (
                            <SelectField
                                id="project-filter-company"
                                label="PT/CV"
                                value={draft.company}
                                onValueChange={(company) => setDraft({ ...draft, company })}
                                options={companies.map((c) => ({
                                    value: String(c.id),
                                    label: c.code + ' · ' + c.legal_name,
                                }))}
                                emptyLabel="Semua PT/CV"
                            />
                        )}
                        {draft.dari && draft.sampai && draft.dari > draft.sampai && (
                            <p role="alert">Tanggal akhir harus sesudah atau sama dengan tanggal awal.</p>
                        )}
                    </div>
                    <DialogFooter>
                        <button
                            className="btn btn-t"
                            type="button"
                            onClick={() => {
                                setDraft({ ...defaults, phase: current.phase, q: current.q });
                                setCustomer(null);
                            }}
                        >
                            Hapus filter
                        </button>
                        <button className="btn" type="button" onClick={() => setFiltering(false)}>
                            Batal
                        </button>
                        <button
                            className="btn btn-p"
                            type="button"
                            disabled={!!draft.sampai && draft.dari > draft.sampai}
                            onClick={() => {
                                setFiltering(false);
                                query.setFilters({ ...draft, client: customer ? String(customer.id) : '' });
                            }}
                        >
                            Terapkan
                        </button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
