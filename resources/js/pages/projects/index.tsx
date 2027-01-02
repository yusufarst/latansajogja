import { actions } from '@/lib/actions';
import { Link, router, usePage } from '@inertiajs/react';
import { ChevronDown, ChevronRight, Ellipsis, Plus } from 'lucide-react';
import { useLayoutEffect, useRef, useState } from 'react';
import ProjectController from '@/actions/App/Http/Controllers/ProjectController';
import { SelectField } from '@/components/companies/fields';
import { ListPagination } from '@/components/list/list-pagination';
import { ListEmpty, ListError, ListSkeleton } from '@/components/list/list-states';
import { ListSearch, ListToolbar } from '@/components/list/list-toolbar';
import type { Paged } from '@/components/list/types';
import { useListQuery } from '@/components/list/use-list-query';
import { ClientPicker } from '@/components/projects/client-picker';
import { CompanyBadge, StatusBadge } from '@/components/projects/badges';
import { newUuid } from '@/lib/uuid';
import {
    DropdownMenu,
    DropdownMenuItem,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { sheetClass } from '@/components/users/sheet-class';
import { useListSearch } from '@/hooks/use-list-search';
import { useMediaQuery } from '@/hooks/use-media-query';
import { useListLoad } from '@/hooks/use-list-load';
import { openNewProject } from '@/hooks/use-new-project';
import AppLayout from '@/layouts/app-layout';
import { listCompanySelectVisible } from '@/lib/company-filter';
import { formatRupiah } from '@/lib/format';
import { rowNumber } from '@/lib/list-query';
import { canStartProject, newProjectBlockedReason } from '@/lib/navigation';
import { cn } from '@/lib/utils';
import { index as companiesIndex } from '@/routes/companies';
import type { ProjectFilters, ProjectRow } from '@/types/project';

function ProjectActions({ project }: { project: ProjectRow }) {
    const action = project.next_action;
    const [uuid] = useState(newUuid);
    const [busy, setBusy] = useState(false);
    return (
        <div className="project-row-actions">
            {action?.method === 'post' ? (
                <button
                    type="button"
                    className="btn btn-s"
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
            ) : action ? (
                <Link className="btn btn-s" href={action.href}>
                    {action.label}
                </Link>
            ) : (
                <Link className="btn btn-s" href={`/projects/${project.id}`}>
                    Buka proyek
                </Link>
            )}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <button type="button" className="ib" aria-label={`Tindakan ${project.number}`}>
                        <Ellipsis className="i" aria-hidden />
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" sideOffset={6} collisionPadding={16}>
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
const defaults = { q: '', status: 'aktif', company: '', client: '' };

/**
 * S-20 Semua proyek (A-PRJ-14): two-line rows below 1024 px; from 1024 px a table where Nomor and Klien sit under
 * Pekerjaan and PT/CV is left out (the number starts with the company code), and from 1440 px every column (§8.3, §10).
 */
// Scroll the status row only. Moving the whole page loses the user's search position.
function revealStatus(button: HTMLElement | null) {
    const strip = button?.parentElement;
    if (!strip || !button) return;
    const bounds = strip.getBoundingClientRect();
    const item = button.getBoundingClientRect();
    const delta = Math.min(0, item.left - bounds.left) || Math.max(0, item.right - bounds.right);
    if (delta) strip.scrollLeft += delta;
}

export default function ProjectsIndex({
    projects,
    filters,
    filterClient,
    statuses,
    canManage,
}: {
    projects: Paged<ProjectRow>;
    filters: ProjectFilters;
    filterClient: { id: number; name: string } | null;
    statuses: Record<string, string>;
    canManage: boolean;
}) {
    const { auth, companies, companyFilter } = usePage().props;
    const table = useMediaQuery('(min-width: 1024px)');
    const full = useMediaQuery('(min-width: 1440px)');
    const { navigating, slow, failed, retry } = useListLoad();
    const searchRef = useRef<HTMLInputElement>(null);
    const statusRef = useRef<HTMLElement>(null);
    useLayoutEffect(() => {
        const strip = statusRef.current;
        if (!strip) return;
        const reveal = () =>
            revealStatus(
                strip.querySelector<HTMLButtonElement>('button:focus') ??
                    strip.querySelector<HTMLButtonElement>('[aria-pressed="true"]'),
            );
        reveal();
        const observer = new ResizeObserver(reveal);
        observer.observe(strip);
        return () => observer.disconnect();
    }, [filters.status]);
    const [pickingClient, setPickingClient] = useState(false);
    const current = {
        q: filters.q,
        status: filters.status,
        company: filters.company ? String(filters.company) : '',
        client: filters.client ? String(filters.client) : '',
    };
    const query = useListQuery(ProjectController.index.url(), current, defaults);
    const search = useListSearch(filters.q, (q) => query.setFilters({ q }));
    const activeFilters =
        Number(current.status !== defaults.status) + Number(current.company !== '') + Number(current.client !== '');
    // The company switcher narrows every list; a list keeps its own select only while it is on all companies (A-DASH-02).
    const showCompany = listCompanySelectVisible(companies, companyFilter, filters.company);
    const canCreate = canManage && canStartProject(auth, companies);
    const blocked = canManage && !canCreate;
    const blockedReason = blocked ? newProjectBlockedReason(auth) : null;
    const canManageCompanies = auth.capabilities.includes('companies.manage');
    const createCompanyLink = canManageCompanies && (
        <Button asChild variant="outline" className="min-h-11 md:min-h-9">
            <Link href={companiesIndex()} data-test="projects-create-company">
                Buat perusahaan
            </Link>
        </Button>
    );

    // Keep creation in the same header for the first project and all subsequent projects.
    const newButton = canCreate ? (
        <Button type="button" className="min-h-11 md:min-h-9" data-test="add-project" onClick={openNewProject}>
            <Plus aria-hidden="true" />
            Buat proyek
        </Button>
    ) : blocked ? (
        <Button
            type="button"
            className="min-h-11 md:min-h-9"
            disabled
            aria-describedby="projects-new-disabled-reason"
            data-test="add-project"
        >
            <Plus aria-hidden="true" />
            Buat proyek
        </Button>
    ) : undefined;

    return (
        <AppLayout
            title="Semua proyek"
            topBar="wordmark"
            actions={newButton}
            tabs={
                <nav ref={statusRef} className="tabs native-status-tabs overflow-x-auto" aria-label="Status proyek">
                    {Object.entries(statuses).map(([value, label]) => (
                        <button
                            key={value}
                            type="button"
                            aria-pressed={filters.status === value}
                            onFocus={(event) => revealStatus(event.currentTarget)}
                            onClick={() => query.setFilters({ status: value })}
                        >
                            {label}
                        </button>
                    ))}
                </nav>
            }
        >
            {blocked && (
                <div
                    id="projects-new-disabled-reason"
                    className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border bg-muted/40 px-3 py-2 text-sm text-muted-foreground"
                    data-test="new-project-blocked-reason"
                >
                    <span>{blockedReason}</span>
                    {createCompanyLink}
                </div>
            )}
            <ListToolbar
                activeFilters={activeFilters}
                search={
                    <ListSearch
                        id="project-search"
                        label="Cari proyek"
                        placeholder="Cari nama, nomor, klien…"
                        text={search.text}
                        onChange={search.change}
                        onEnter={search.flush}
                        inputRef={searchRef}
                    />
                }
                filters={
                    <>
                        {!table && (
                            <SelectField
                                id="project-filter-status"
                                label="Status"
                                className="md:w-60"
                                value={filters.status}
                                onValueChange={(status) => query.setFilters({ status })}
                                options={Object.entries(statuses).map(([value, label]) => ({ value, label }))}
                            />
                        )}
                        <div className="grid content-start gap-2 md:w-52">
                            <Label htmlFor="project-filter-client">Klien</Label>
                            <Button
                                id="project-filter-client"
                                type="button"
                                variant="outline"
                                className="h-11 min-w-0 justify-between font-normal md:h-9"
                                onClick={() => setPickingClient(true)}
                            >
                                <span className="truncate">{filterClient?.name ?? 'Semua klien'}</span>
                                <ChevronDown className="size-4 shrink-0 opacity-50" aria-hidden="true" />
                            </Button>
                        </div>
                        {showCompany && (
                            <SelectField
                                id="project-filter-company"
                                label="PT/CV"
                                className="md:w-44"
                                value={current.company}
                                onValueChange={(company) => query.setFilters({ company })}
                                options={companies.map((c) => ({
                                    value: String(c.id),
                                    label: `${c.code} · ${c.legal_name}`,
                                }))}
                                emptyLabel="Semua PT/CV"
                            />
                        )}
                    </>
                }
            />

            <div
                data-test="projects-list"
                aria-busy={navigating}
                className={cn(
                    'grid grid-cols-[minmax(0,1fr)] gap-4 transition-opacity',
                    navigating && !slow && 'opacity-60',
                )}
            >
                {failed ? (
                    <ListError onRetry={retry} />
                ) : slow ? (
                    <ListSkeleton />
                ) : projects.meta.total === 0 ? (
                    <ListEmpty
                        emptyText="Belum ada proyek."
                        query={filters.q}
                        hasFilters={query.hasFilters}
                        onClearSearch={() => search.applyNow('')}
                        onClearFilters={query.clearFilters}
                    />
                ) : !table ? (
                    <ul className="divide-y divide-border border-y border-border">
                        {projects.data.map((project, index) => (
                            <li key={project.id} className="project-compact-row">
                                <Link
                                    href={`/projects/${project.id}`}
                                    data-test={`project-row-${project.id}`}
                                    className="flex min-h-16 items-start gap-3 rounded-md py-3 outline-none hover:bg-muted/60 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    <span
                                        className="w-8 shrink-0 pt-0.5 text-right text-sm text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(projects.meta, index)}.
                                    </span>
                                    <span className="grid min-w-0 flex-1 gap-1">
                                        <span className="flex items-start justify-between gap-3">
                                            <span className="min-w-0 font-medium break-words">{project.title}</span>
                                            <span className="shrink-0 text-sm whitespace-nowrap tabular-nums">
                                                {formatRupiah(project.value)}
                                            </span>
                                        </span>
                                        <span className="text-sm break-words text-muted-foreground">
                                            {project.client.name} · {project.number}
                                        </span>
                                        <span className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                                            <StatusBadge status={project.status} label={project.status_label} />
                                            {project.next_step && (
                                                <span className="break-words text-muted-foreground">
                                                    {project.next_step}
                                                </span>
                                            )}
                                        </span>
                                    </span>
                                    <ChevronRight
                                        className="mt-1 size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                                <ProjectActions project={project} />
                            </li>
                        ))}
                    </ul>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow className="hover:bg-transparent">
                                <TableHead className="w-12 text-right">No.</TableHead>
                                {full && <TableHead>Nomor</TableHead>}
                                <TableHead>Pekerjaan</TableHead>
                                {full && <TableHead>Klien</TableHead>}
                                {full && <TableHead>PT/CV</TableHead>}
                                <TableHead>Status</TableHead>
                                <TableHead className="text-right">Nilai</TableHead>
                                <TableHead>Langkah</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {projects.data.map((project, index) => (
                                <TableRow
                                    key={project.id}
                                    data-test={`project-row-${project.id}`}
                                    className="cursor-pointer"
                                    onClick={(event) => {
                                        if (!(event.target as HTMLElement).closest('a,button')) {
                                            router.visit(`/projects/${project.id}`);
                                        }
                                    }}
                                >
                                    <TableCell
                                        className="text-right align-top text-muted-foreground tabular-nums"
                                        data-test="list-row-number"
                                    >
                                        {rowNumber(projects.meta, index)}
                                    </TableCell>
                                    {full && (
                                        <TableCell className="align-top whitespace-nowrap tabular-nums">
                                            {project.number}
                                        </TableCell>
                                    )}
                                    <TableCell className="max-w-72 align-top whitespace-normal">
                                        <Link
                                            href={`/projects/${project.id}`}
                                            className="font-medium break-words underline-offset-4 hover:underline focus-visible:underline"
                                        >
                                            {project.title}
                                        </Link>
                                        {!full && (
                                            <div className="text-sm break-words text-muted-foreground">
                                                {project.number} · {project.client.name}
                                            </div>
                                        )}
                                    </TableCell>
                                    {full && (
                                        <TableCell className="max-w-56 align-top break-words whitespace-normal">
                                            {project.client.name}
                                        </TableCell>
                                    )}
                                    {full && (
                                        <TableCell className="align-top">
                                            <CompanyBadge company={project.company} />
                                        </TableCell>
                                    )}
                                    <TableCell className="align-top">
                                        <StatusBadge status={project.status} label={project.status_label} />
                                    </TableCell>
                                    <TableCell className="text-right align-top whitespace-nowrap tabular-nums">
                                        {formatRupiah(project.value)}
                                    </TableCell>
                                    <TableCell className="max-w-56 align-top break-words whitespace-normal text-muted-foreground">
                                        <div>{project.next_step ?? '—'}</div>
                                        <ProjectActions project={project} />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
                {!failed && !slow && <ListPagination meta={projects.meta} onPage={query.goToPage} />}
            </div>

            <Dialog open={pickingClient} onOpenChange={setPickingClient}>
                <DialogContent className={sheetClass}>
                    <DialogHeader>
                        <DialogTitle>Pilih klien</DialogTitle>
                        <DialogDescription>Daftar proyek hanya menampilkan proyek klien ini.</DialogDescription>
                    </DialogHeader>
                    {pickingClient && (
                        <ClientPicker
                            value={null}
                            canCreate={false}
                            onChange={(client) => {
                                setPickingClient(false);
                                query.setFilters({ client: client ? String(client.id) : '' });
                            }}
                        />
                    )}
                    <DialogFooter>
                        {filterClient && (
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 md:min-h-9"
                                onClick={() => {
                                    setPickingClient(false);
                                    query.setFilters({ client: '' });
                                }}
                            >
                                Semua klien
                            </Button>
                        )}
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            onClick={() => setPickingClient(false)}
                        >
                            Tutup
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
