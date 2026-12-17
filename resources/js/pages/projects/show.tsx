import { Link, router } from '@inertiajs/react';
import { ChevronDown, EllipsisVertical } from 'lucide-react';
import { useRef, useState } from 'react';
import { BillingStage } from '@/components/billing/billing-stage';
import { ActivityStage } from '@/components/projects/activity-stage';
import { CompletionStage } from '@/components/projects/completion-stage';
import { LifecycleDialogs } from '@/components/projects/lifecycle-dialogs';
import type { LifecycleDialog } from '@/components/projects/lifecycle-dialogs';
import { CompanyBadge, StatusBadge } from '@/components/projects/badges';
import { DocumentsStage } from '@/components/documents/pack/documents-stage';
import { CostsStage } from '@/components/projects/costs-stage';
import { DeliveriesStage } from '@/components/projects/deliveries-stage';
import { ItemGrid } from '@/components/projects/item-grid/item-grid';
import { OrderStage } from '@/components/projects/order-stage';
import { ProjectDialog } from '@/components/projects/project-dialog';
import type { ProjectDialogMode } from '@/components/projects/project-dialog';
import { ProjectLinks, StageRail, StageSelect, viewedKey } from '@/components/projects/stage-rail';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useMediaQuery } from '@/hooks/use-media-query';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { formatRupiah } from '@/lib/format';
import { newUuid } from '@/lib/uuid';
import { index as projectsIndex } from '@/routes/projects';
import type { NextStepButton, ProjectShowProps } from '@/types/project';

/** What a stage with nothing to show says: the plain fact, never a fabricated record. */
const EMPTY_STAGE: Record<string, string> = {};

/**
 * S-22 Proyek (A-PRJ-13): the header, *Langkah berikutnya*, the stage rail (a *Tahap* selector below 1024 px) and the
 * stage on view (S-23 Barang & Harga, S-24 Penawaran & Pesanan, S-25 Pengiriman, S-27 Selesai) or a page beside the
 * stages (S-28 Dokumen proyek, S-29 Biaya & Pembelian, S-32 Riwayat).
 */
export default function ProjectShow({
    project,
    stage,
    rail,
    nextStep,
    availability,
    items,
    tax,
    order,
    uploads,
    costs,
    deliveries,
    billing,
    documents,
    completion,
    activity,
    links,
}: ProjectShowProps) {
    const wide = useMediaQuery('(min-width: 768px)');
    // A next step that posts (rule 3 *Buat penawaran*) keeps one client_uuid for the page visit.
    const stepUuid = useRef(newUuid());
    const [posting, setPosting] = useState(false);
    const [dialog, setDialog] = useState<ProjectDialogMode | null>(null);
    // *Selesaikan proyek* from the next step arrives with `?selesaikan=1` and opens its confirmation once.
    const [lifecycle, setLifecycle] = useState<LifecycleDialog | null>(
        completion?.open_dialog && availability['A-PRJ-09'].enabled ? 'complete' : null,
    );
    const viewing = viewedKey(rail, stage);
    // Dokumen proyek and Biaya & Pembelian are pages beside the stages: their label comes from the link, not from the rail.
    const beside = stage === 'costs' || stage === 'documents' || stage === 'activity';
    const viewed = beside ? links.find((link) => link.current) : rail.find((item) => item.key === viewing);
    const grid = stage === 'items' && items !== null && tax !== null;
    const edit = availability['A-PRJ-03'];
    const duplicate = availability['A-PRJ-02'];
    const finish = availability['A-PRJ-09'];
    const cancel = availability['A-PRJ-12'];
    const hasMenu = edit.visible || duplicate.visible || finish.visible || cancel.visible;

    const stepButton = (step: NextStepButton, primary: boolean) => {
        const size = 'min-h-11 md:min-h-9';
        if (step.method === 'post') {
            return (
                <Button
                    type="button"
                    variant={primary ? 'default' : 'outline'}
                    className={size}
                    disabled={posting}
                    data-test={primary ? 'next-step-button' : undefined}
                    onClick={() =>
                        router.post(
                            step.href,
                            { ...step.data, client_uuid: stepUuid.current },
                            { onStart: () => setPosting(true), onFinish: () => setPosting(false) },
                        )
                    }
                >
                    {step.label}
                </Button>
            );
        }

        return (
            <Button
                asChild
                variant={primary ? 'default' : 'outline'}
                className={size}
                data-test={primary ? 'next-step-button' : undefined}
            >
                <Link href={step.href}>{step.label}</Link>
            </Button>
        );
    };

    const menuItems = (
        <>
            {edit.visible && (
                <DropdownMenuItem
                    disabled={!edit.enabled}
                    data-action="A-PRJ-03"
                    onSelect={() => setDialog('edit')}
                    className="min-h-11 items-start py-2 md:min-h-0"
                >
                    <span className="grid gap-0.5">
                        <span>{actions['A-PRJ-03'].label}</span>
                        {!edit.enabled && edit.reason && (
                            <span className="text-xs whitespace-normal text-muted-foreground">{edit.reason}</span>
                        )}
                    </span>
                </DropdownMenuItem>
            )}
            {duplicate.visible && (
                <DropdownMenuItem
                    disabled={!duplicate.enabled}
                    data-action="A-PRJ-02"
                    onSelect={() => setDialog('duplicate')}
                    className="min-h-11 items-start py-2 md:min-h-0"
                >
                    <span>{actions['A-PRJ-02'].label}</span>
                </DropdownMenuItem>
            )}
            {finish.visible && (
                <DropdownMenuItem
                    disabled={!finish.enabled}
                    data-action="A-PRJ-09"
                    onSelect={() => setLifecycle('complete')}
                    className="min-h-11 items-start py-2 md:min-h-0"
                >
                    <span className="grid gap-0.5">
                        <span>{actions['A-PRJ-09'].label}</span>
                        {!finish.enabled && finish.reason && (
                            <span className="text-xs whitespace-normal text-muted-foreground">{finish.reason}</span>
                        )}
                    </span>
                </DropdownMenuItem>
            )}
            {cancel.visible && (
                <>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem
                        variant="destructive"
                        disabled={!cancel.enabled}
                        data-action="A-PRJ-12"
                        onSelect={() => setLifecycle('cancel')}
                        className="min-h-11 items-start py-2 md:min-h-0"
                    >
                        <span className="grid gap-0.5">
                            <span>{actions['A-PRJ-12'].label}</span>
                            {!cancel.enabled && cancel.reason && (
                                <span className="text-xs whitespace-normal text-muted-foreground">{cancel.reason}</span>
                            )}
                        </span>
                    </DropdownMenuItem>
                </>
            )}
        </>
    );

    const overflow = hasMenu ? (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                {wide ? (
                    <Button type="button" variant="outline" className="min-h-9" data-test="overflow-menu">
                        Lainnya
                        <ChevronDown aria-hidden="true" />
                    </Button>
                ) : (
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        className="size-11"
                        aria-label="Lainnya"
                        data-test="overflow-menu"
                    >
                        <EllipsisVertical aria-hidden="true" />
                    </Button>
                )}
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-64 max-w-[calc(100vw-2rem)]">
                {menuItems}
            </DropdownMenuContent>
        </DropdownMenu>
    ) : undefined;

    return (
        <AppLayout
            title={project.title}
            topBarTitle={viewed && stage ? `${viewed.label} · ${project.number}` : project.number}
            topBar="back"
            backHref={projectsIndex()}
            hideBottomBar={
                (grid && availability['A-PRJ-04'].enabled) ||
                // The sticky bar of *Finalkan terpilih* takes the bottom of a phone.
                (stage === 'documents' &&
                    !wide &&
                    documents !== null &&
                    documents.availability['A-DOC-07'].visible &&
                    documents.summary.drafts > 0)
            }
            context={
                <>
                    <Link href={projectsIndex()} className="underline-offset-4 hover:underline focus-visible:underline">
                        Proyek
                    </Link>{' '}
                    › <span data-test="project-number">{project.number}</span>
                </>
            }
            actions={wide ? overflow : undefined}
            topBarAction={wide ? undefined : overflow}
        >
            <section aria-label="Data proyek" className="grid gap-2 text-sm" data-test="project-header">
                <p className="break-words">
                    <span data-test="project-client">{project.client.name}</span>
                    {project.unit && <> · {project.unit.name}</>}
                </p>
                <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <CompanyBadge company={project.company} withName />
                    <StatusBadge status={project.status} label={project.status_label} />
                    <span className="text-muted-foreground" data-test="project-channel">
                        {project.channel_label}
                    </span>
                </div>
                {project.contact && (
                    <p className="break-words text-muted-foreground">
                        PIC:{' '}
                        {[project.contact.name, project.contact.position, project.contact.phone]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                )}
                <p className="flex items-baseline justify-between gap-4 md:justify-start">
                    <span className="text-muted-foreground">Nilai proyek</span>
                    <span className="text-base font-semibold tabular-nums" data-test="project-value">
                        {formatRupiah(project.value)}
                    </span>
                </p>
            </section>

            {nextStep.text && (
                <section
                    aria-labelledby="next-step-heading"
                    data-test="next-step"
                    className="grid gap-2 border-y border-border py-3 md:flex md:flex-wrap md:items-center md:justify-between md:gap-4"
                >
                    <div className="grid gap-0.5">
                        <h2 id="next-step-heading" className="text-sm font-medium text-muted-foreground">
                            Langkah berikutnya
                        </h2>
                        <p className="font-medium break-words" data-test="next-step-text">
                            {nextStep.text}
                        </p>
                    </div>
                    {(nextStep.button || nextStep.secondary) && (
                        <div className="flex flex-wrap items-center gap-2">
                            {nextStep.secondary && stepButton(nextStep.secondary, false)}
                            {nextStep.button && stepButton(nextStep.button, true)}
                        </div>
                    )}
                </section>
            )}

            <div className="grid gap-6 lg:grid-cols-[14rem_minmax(0,1fr)]">
                <aside className="grid content-start gap-4">
                    <StageSelect
                        rail={rail}
                        viewing={beside ? undefined : viewing}
                        page={beside && viewed ? { key: `page-${stage}`, label: viewed.label } : undefined}
                    />
                    <div className="hidden lg:block">
                        <StageRail rail={rail} viewing={beside ? undefined : viewing} />
                    </div>
                    <ProjectLinks links={links} />
                </aside>

                <div className="min-w-0" data-test="stage-content" data-stage={beside ? stage : viewing}>
                    {grid ? (
                        <>
                            <h2 className="mb-3 text-lg font-semibold">{viewed?.label ?? 'Barang & Harga'}</h2>
                            <ItemGrid
                                key={project.id}
                                project={project}
                                items={items}
                                tax={tax}
                                availability={availability['A-PRJ-04']}
                            />
                        </>
                    ) : stage === 'order' && order !== null ? (
                        <OrderStage
                            key={project.id}
                            project={project}
                            label={viewed?.label ?? 'Penawaran & Pesanan'}
                            order={order}
                            record={availability['A-PRJ-07']}
                            remove={availability['A-PRJ-08']}
                            create={availability['A-DOC-02']}
                            uploads={uploads}
                            upload={availability['A-DOC-14']}
                            removeUpload={availability['A-DOC-16']}
                        />
                    ) : stage === 'costs' && costs !== null ? (
                        <CostsStage
                            key={project.id}
                            label={viewed?.label ?? 'Biaya & Pembelian'}
                            projectId={project.id}
                            costs={costs}
                        />
                    ) : stage === 'deliveries' && deliveries !== null ? (
                        <DeliveriesStage
                            key={project.id}
                            label={viewed?.label ?? 'Pengiriman'}
                            project={project}
                            view={deliveries}
                        />
                    ) : stage === 'billing' && billing !== null ? (
                        <BillingStage
                            key={project.id}
                            label={viewed?.label ?? 'Tagihan & Pembayaran'}
                            project={project}
                            view={billing}
                        />
                    ) : stage === 'completion' && completion !== null ? (
                        <CompletionStage
                            key={project.id}
                            label={viewed?.label ?? 'Selesai'}
                            project={project}
                            view={completion}
                            availability={availability}
                            onAction={setLifecycle}
                        />
                    ) : stage === 'activity' && activity !== null ? (
                        <ActivityStage label={viewed?.label ?? 'Riwayat'} project={project} entries={activity} />
                    ) : stage === 'documents' && documents !== null ? (
                        <DocumentsStage
                            key={project.id}
                            label={viewed?.label ?? 'Dokumen proyek'}
                            project={project}
                            view={documents}
                        />
                    ) : (
                        <div className="grid gap-2" data-test="stage-empty">
                            <h2 className="text-lg font-semibold">{viewed?.label ?? 'Proyek'}</h2>
                            <p className="text-sm text-muted-foreground">
                                {EMPTY_STAGE[viewing ?? ''] ?? 'Belum ada yang perlu dilakukan di tahap ini.'}
                            </p>
                        </div>
                    )}
                </div>
            </div>

            <LifecycleDialogs
                project={project}
                dialog={lifecycle}
                checks={completion?.checks ?? null}
                onClose={() => setLifecycle(null)}
            />
            {dialog && (
                <ProjectDialog
                    key={dialog}
                    open
                    mode={dialog}
                    project={project}
                    onOpenChange={(open) => !open && setDialog(null)}
                />
            )}
        </AppLayout>
    );
}
