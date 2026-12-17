import { Link, router } from '@inertiajs/react';
import { usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useState } from 'react';
import CompanyActivationController from '@/actions/App/Http/Controllers/Settings/CompanyActivationController';
import { BankAccountsTab } from '@/components/companies/bank-accounts-tab';
import { ConfirmDialog } from '@/components/companies/confirm-dialog';
import { FilesTab } from '@/components/companies/files-tab';
import { IdentityTab } from '@/components/companies/identity-tab';
import { SignatoriesTab } from '@/components/companies/signatories-tab';
import { TaxTab } from '@/components/companies/tax-tab';
import { TextsTab } from '@/components/companies/texts-tab';
import { isTabSlug, tabLabels, tabSlugs } from '@/components/companies/types';
import type {
    Availability,
    BankAccount,
    CompanyDetail,
    CompanyFile,
    Signatory,
    TabSlug,
    TaxSetting,
} from '@/components/companies/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useMediaQuery } from '@/hooks/use-media-query';
import AppLayout from '@/layouts/app-layout';
import { actions } from '@/lib/actions';
import { fillCopy } from '@/lib/copy';
import { index, show } from '@/routes/companies';

type ShowProps = {
    company: CompanyDetail;
    bankAccounts: BankAccount[];
    signatories: Signatory[];
    taxSettings: TaxSetting[];
    currentTaxId: number | null;
    files: CompanyFile[];
    fileKinds: Record<string, string>;
    documentTypes: string[];
    legalForms: string[];
    poTitles: string[];
    today: string;
    availability: Partial<Record<'A-CO-02' | 'A-CO-09' | 'A-CO-10' | 'A-CO-12', Availability>>;
    codeLockedReason: string | null;
};

const tabFromUrl = (url: string): TabSlug | null => {
    const tab = new URLSearchParams(url.split('?')[1] ?? '').get('tab');

    return isTabSlug(tab) ? tab : null;
};

/** S-70 Perusahaan › one company: identity, bank accounts, signatories, tax, document texts and files. */
export default function CompanyShow(props: ShowProps) {
    const { company, availability } = props;
    const isWide = useMediaQuery('(min-width: 768px)');
    const urlTab = tabFromUrl(usePage().url);

    // The query (`?tab=`) is the source; a redirect without it keeps the section the user was in (phones).
    const [seenTab, setSeenTab] = useState<TabSlug | null>(urlTab);
    const [section, setSection] = useState<TabSlug | null>(urlTab);
    if (urlTab !== seenTab) {
        setSeenTab(urlTab);
        if (urlTab !== null) {
            setSection(urlTab);
        }
    }

    const [deactivating, setDeactivating] = useState(false);
    const [busy, setBusy] = useState(false);

    const select = (next: TabSlug | null) => {
        setSection(next);
        router.replace({
            url: show.url(company.id, next ? { query: { tab: next } } : undefined),
            preserveScroll: true,
            preserveState: true,
        });
    };

    const runActivation = (url: string, after?: () => void) =>
        router.post(
            url,
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onSuccess: () => after?.(),
                onFinish: () => setBusy(false),
            },
        );

    const deactivate = availability['A-CO-09'];
    const activate = availability['A-CO-12'];

    useEffect(() => {
        const listener = (event: KeyboardEvent) => {
            if (!(event.ctrlKey || event.metaKey) || event.altKey || event.key.toLowerCase() !== 's') {
                return;
            }
            const scope =
                window.document.querySelector('[role="dialog"][data-state="open"]') ??
                window.document.getElementById('konten');
            if (!(scope instanceof HTMLElement)) {
                return;
            }
            const form = Array.from(scope.querySelectorAll('form')).find((candidate) => {
                if (candidate.closest('[hidden]') !== null) {
                    return false;
                }
                const insideButton = candidate.querySelector<HTMLButtonElement>('button[type="submit"]');
                const linkedButton = candidate.id
                    ? scope.querySelector<HTMLButtonElement>(`button[type="submit"][form="${candidate.id}"]`)
                    : null;
                const button = insideButton ?? linkedButton;

                return button !== null && !button.disabled;
            });
            if (!form) {
                return;
            }
            const insideButton = form.querySelector<HTMLButtonElement>('button[type="submit"]');
            const submitButton =
                insideButton ??
                (form.id
                    ? scope.querySelector<HTMLButtonElement>(`button[type="submit"][form="${form.id}"]`)
                    : null);
            event.preventDefault();
            form.requestSubmit(submitButton);
        };

        window.document.addEventListener('keydown', listener);

        return () => window.document.removeEventListener('keydown', listener);
    }, []);

    const panel = (slug: TabSlug) => {
        switch (slug) {
            case 'identitas':
                return (
                    <IdentityTab
                        company={company}
                        legalForms={props.legalForms}
                        codeLockedReason={props.codeLockedReason}
                    />
                );
            case 'rekening':
                return <BankAccountsTab companyId={company.id} accounts={props.bankAccounts} />;
            case 'penanda-tangan':
                return (
                    <SignatoriesTab
                        company={company}
                        signatories={props.signatories}
                        documentTypes={props.documentTypes}
                        imagesAvailability={availability['A-CO-10']}
                    />
                );
            case 'pajak':
                return (
                    <TaxTab
                        companyId={company.id}
                        taxSettings={props.taxSettings}
                        currentTaxId={props.currentTaxId}
                        today={props.today}
                    />
                );
            case 'teks':
                return <TextsTab company={company} poTitles={props.poTitles} />;
            case 'dokumen':
                return <FilesTab companyId={company.id} files={props.files} fileKinds={props.fileKinds} />;
        }
    };

    return (
        <AppLayout
            title={company.legal_name}
            context={
                <>
                    Pengaturan ›{' '}
                    <Link href={index()} className="underline-offset-4 hover:underline focus-visible:underline">
                        Perusahaan
                    </Link>
                </>
            }
            topBar="back"
            backHref={index()}
            actions={
                <div className="flex flex-col items-end gap-1">
                    {deactivate?.visible && (
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 md:min-h-9"
                            disabled={!deactivate.enabled || busy}
                            aria-describedby={!deactivate.enabled ? 'deactivate-reason' : undefined}
                            data-action="A-CO-09"
                            onClick={() => setDeactivating(true)}
                        >
                            {actions['A-CO-09'].label}
                        </Button>
                    )}
                    {deactivate?.visible && !deactivate.enabled && deactivate.reason && (
                        <p id="deactivate-reason" className="max-w-64 text-right text-sm text-muted-foreground">
                            {deactivate.reason}
                        </p>
                    )}
                    {activate?.visible && (
                        <Button
                            type="button"
                            className="min-h-11 md:min-h-9"
                            disabled={!activate.enabled || busy}
                            aria-describedby={!activate.enabled ? 'activate-reason' : undefined}
                            data-action="A-CO-12"
                            onClick={() => runActivation(CompanyActivationController.store.url(company.id))}
                        >
                            {busy && <Spinner />}
                            {actions['A-CO-12'].label}
                        </Button>
                    )}
                    {activate?.visible && !activate.enabled && activate.reason && (
                        <p id="activate-reason" className="max-w-64 text-right text-sm text-muted-foreground">
                            {activate.reason}
                        </p>
                    )}
                </div>
            }
        >
            <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                <Badge variant="secondary">{company.code}</Badge>
                {company.legal_form && <span>{company.legal_form}</span>}
                {!company.is_active && <Badge variant="secondary">Nonaktif</Badge>}
            </div>

            {isWide ? (
                <Tabs value={section ?? 'identitas'} onValueChange={(value) => select(value as TabSlug)}>
                    <TabsList aria-label="Bagian perusahaan">
                        {tabSlugs.map((slug) => (
                            <TabsTrigger key={slug} value={slug} data-test={`company-tab-${slug}`}>
                                {tabLabels[slug]}
                            </TabsTrigger>
                        ))}
                    </TabsList>
                    {tabSlugs.map((slug) => (
                        <TabsContent key={slug} value={slug}>
                            {panel(slug)}
                        </TabsContent>
                    ))}
                </Tabs>
            ) : section === null ? (
                <nav aria-label="Bagian perusahaan">
                    <ul className="divide-y divide-border border-y border-border">
                        {tabSlugs.map((slug) => (
                            <li key={slug}>
                                <button
                                    type="button"
                                    data-test={`company-tab-${slug}`}
                                    className="flex min-h-11 w-full items-center justify-between gap-3 rounded-md py-3 text-left outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                    onClick={() => select(slug)}
                                >
                                    <span>{tabLabels[slug]}</span>
                                    <ChevronRight
                                        className="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </button>
                            </li>
                        ))}
                    </ul>
                </nav>
            ) : (
                <div className="grid gap-4">
                    <div className="flex items-center gap-2">
                        <Button type="button" variant="ghost" className="-ml-3 min-h-11" onClick={() => select(null)}>
                            <ChevronLeft aria-hidden="true" />
                            Semua bagian
                        </Button>
                    </div>
                    <h2 className="text-lg font-semibold">{tabLabels[section]}</h2>
                    {panel(section)}
                </div>
            )}

            <ConfirmDialog
                action="A-CO-09"
                open={deactivating}
                busy={busy}
                destructive
                text={fillCopy(actions['A-CO-09'].confirmation.text, { perusahaan: company.legal_name })}
                onCancel={() => setDeactivating(false)}
                onConfirm={() =>
                    runActivation(CompanyActivationController.destroy.url(company.id), () => setDeactivating(false))
                }
            />
        </AppLayout>
    );
}
