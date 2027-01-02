import { Link, router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { BillingStage } from '@/components/billing/billing-stage';
import { ActivityStage } from '@/components/projects/activity-stage';
import { CompletionStage } from '@/components/projects/completion-stage';
import { LifecycleDialogs } from '@/components/projects/lifecycle-dialogs';
import type { LifecycleDialog } from '@/components/projects/lifecycle-dialogs';
import { UploadsSection } from '@/components/projects/uploads-section';
import { DocumentsStage } from '@/components/documents/pack/documents-stage';
import { CostsStage } from '@/components/projects/costs-stage';
import { DeliveriesStage } from '@/components/projects/deliveries-stage';
import { ItemGrid } from '@/components/projects/item-grid/item-grid';
import { OrderStage } from '@/components/projects/order-stage';
import { ProjectDialog } from '@/components/projects/project-dialog';
import type { ProjectDialogMode } from '@/components/projects/project-dialog';
import { ProjectTitle } from '@/components/projects/project-title';
import { viewedKey } from '@/components/projects/stage-rail';
import { WorkPanel } from '@/components/projects/work-panel';
import { WorkspaceTabs } from '@/components/projects/workspace-tabs';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem, DropdownMenuSeparator } from '@/components/ui/dropdown-menu';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { newUuid } from '@/lib/uuid';
import type { NextStepButton, ProjectShowProps } from '@/types/project';

/** What a stage with nothing to show says: the plain fact, never a fabricated record. */
const EMPTY_STAGE: Record<string, string> = {};

/** One project, one workspace. Every tab retains the server-supplied target and stage permissions. */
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
    const { url } = usePage();
    const receiving = stage === 'documents' && new URL(url, 'http://local').searchParams.get('section') === 'uploads';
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

    const stepButton = (step: NextStepButton, primary: boolean, closePanel?: () => void) => {
        const size = 'min-h-11 md:min-h-9';
        if (step.method === 'post') {
            return (
                <Button
                    type="button"
                    variant={primary ? 'default' : 'outline'}
                    className={size}
                    disabled={posting}
                    data-action="A-PRJ-15"
                    title={actions['A-PRJ-15'].label}
                    data-test={primary ? 'next-step-button' : undefined}
                    onClick={() => {
                        closePanel?.();
                        router.post(
                            step.href,
                            { ...step.data, client_uuid: stepUuid.current },
                            { onStart: () => setPosting(true), onFinish: () => setPosting(false) },
                        );
                    }}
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
                data-action="A-PRJ-15"
                title={actions['A-PRJ-15'].label}
                data-test={primary ? 'next-step-button' : undefined}
            >
                <Link href={step.href} onClick={closePanel}>
                    {step.label}
                </Link>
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

    const scopeMenu = (
        <>
            {documents && (
                <>
                    {documents.availability['A-PRJ-06'].visible && (
                        <DropdownMenuItem
                            data-test="open-facts"
                            disabled={!documents.availability['A-PRJ-06'].enabled}
                            onSelect={() => router.visit(`/projects/${project.id}/documents?lengkapi=1`)}
                        >
                            Data untuk dokumen
                        </DropdownMenuItem>
                    )}
                    {documents.availability['A-DOC-01'].visible && (
                        <DropdownMenuItem
                            data-test="open-pack"
                            disabled={!documents.availability['A-DOC-01'].enabled}
                            onSelect={() => router.visit(`/projects/${project.id}/documents?susunan=1`)}
                        >
                            Pilih dokumen
                        </DropdownMenuItem>
                    )}
                    {documents.availability['A-DOC-09'].visible &&
                        (documents.zip.enabled ? (
                            <DropdownMenuItem asChild>
                                <a href={documents.zip.href} data-action="A-DOC-09" data-test="zip-download">
                                    {actions['A-DOC-09'].label}
                                </a>
                            </DropdownMenuItem>
                        ) : (
                            <DropdownMenuItem
                                disabled
                                data-test="zip-download"
                                title={documents.zip.reason ?? undefined}
                            >
                                {actions['A-DOC-09'].label}
                            </DropdownMenuItem>
                        ))}
                    {hasMenu && <DropdownMenuSeparator />}
                </>
            )}
            {hasMenu && menuItems}
        </>
    );
    return (
        <AppLayout
            title={project.title}
            workspaceTitle={<ProjectTitle client={project.client.name} heading menu={scopeMenu} />}
            workspaceActions={
                <>
                    <WorkPanel
                        key={project.id + '/' + stage}
                        project={project}
                        documents={documents}
                        links={links}
                        renderNext={(close) => (
                            <>
                                {nextStep.secondary && stepButton(nextStep.secondary, false, close)}
                                {nextStep.button && stepButton(nextStep.button, true, close)}
                            </>
                        )}
                        rail={rail}
                        viewing={beside ? undefined : viewing}
                        nextStep={nextStep}
                    />
                </>
            }
        >
            <WorkspaceTabs
                rail={rail}
                links={links}
                current={receiving ? 'uploads' : beside ? (stage ?? undefined) : viewing}
            />
            <div
                className="stack"
                data-test="stage-content"
                data-stage={receiving ? 'uploads' : beside ? stage : viewing}
            >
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
                ) : receiving && documents ? (
                    <UploadsSection
                        project={project}
                        uploads={documents.uploads}
                        today={documents.today}
                        upload={documents.availability['A-DOC-14']}
                        remove={documents.availability['A-DOC-16']}
                        required={documents.uploads.required}
                    />
                ) : stage === 'documents' && documents !== null ? (
                    <DocumentsStage
                        key={url}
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
