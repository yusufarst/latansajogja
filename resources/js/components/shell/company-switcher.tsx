import { router, usePage } from '@inertiajs/react';
import { Check, ChevronDown } from 'lucide-react';
import { Icon } from '@/components/native/icon';
import { useState } from 'react';
import CompanyFilterController from '@/actions/App/Http/Controllers/CompanyFilterController';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { activeCompany, switcherLabel, switcherValue } from '@/lib/company-filter';

/** Sends the choice (A-DASH-02): the server stores it per user and reloads the page with the lists and figures narrowed. */
function useCompanyChoice() {
    const [busy, setBusy] = useState(false);

    return {
        busy,
        choose: (value: string) =>
            router.put(
                CompanyFilterController.update.url(),
                { company: value },
                { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) },
            ),
    };
}

function Options({ value, onChoose }: { value: string; onChoose: (value: string) => void }) {
    const { companies } = usePage().props;

    return (
        <>
            <DropdownMenuLabel className="text-xs font-medium text-muted-foreground">Tampilkan data</DropdownMenuLabel>
            <DropdownMenuRadioGroup value={value} onValueChange={onChoose}>
                <DropdownMenuRadioItem
                    value="all"
                    aria-current={value === 'all' ? 'true' : undefined}
                    data-test="company-option-all"
                >
                    <span className="grow">Semua perusahaan</span>
                    {value === 'all' && <Check className="i" aria-hidden />}
                </DropdownMenuRadioItem>
                {companies.map((company) => (
                    <DropdownMenuRadioItem
                        key={company.id}
                        value={String(company.id)}
                        aria-current={value === String(company.id) ? 'true' : undefined}
                        data-test={`company-option-${company.id}`}
                    >
                        <span className="grid min-w-0 grow">
                            <span className="font-medium">{company.code}</span>
                            <span className="text-xs break-words whitespace-normal text-muted-foreground">
                                {company.legal_name}
                            </span>
                        </span>
                        {value === String(company.id) && <Check className="i" aria-hidden />}
                    </DropdownMenuRadioItem>
                ))}
            </DropdownMenuRadioGroup>
        </>
    );
}

/**
 * The company switcher (A-DASH-02, docs/04 §7.2), offered only to a user with more than one company in scope: the
 * two-line control below the identity row of the sidebar and the rail (an icon on the rail), and a compact button in
 * the phone top bar. Lists and figures follow it; the choice is remembered per user.
 */
export function CompanySwitcher({ variant }: { variant: 'sidebar' | 'bar' }) {
    const { companies, companyFilter: stored, workspace } = usePage().props;
    const companyFilter = workspace.company ?? stored;
    const { busy, choose } = useCompanyChoice();

    if (companies.length === 0) return null;
    if (companies.length === 1)
        return variant === 'sidebar' ? (
            <>
                <div className="org-switch">
                    <div title={switcherLabel(companies[0])}>
                        <Icon name="building" />
                        <span className="clip">{companies[0].legal_name}</span>
                    </div>
                </div>
                <div className="sep" role="separator" />
            </>
        ) : null;
    const active = activeCompany(companyFilter, companies);
    const value = switcherValue(companyFilter, companies);

    if (variant === 'bar') {
        return (
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        type="button"
                        variant="outline"
                        className="h-11 max-w-36 min-w-0 gap-1.5 px-3"
                        aria-label={`Perusahaan: ${switcherLabel(active)}`}
                        aria-busy={busy}
                        data-test="company-switcher"
                    >
                        <span className="truncate text-sm">{active ? active.code : 'Semua'}</span>
                        <ChevronDown className="size-4 shrink-0" aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="start"
                    sideOffset={6}
                    collisionPadding={16}
                    className="company-choices keep"
                >
                    <Options value={value} onChoose={choose} />
                </DropdownMenuContent>
            </DropdownMenu>
        );
    }

    return (
        <>
            <div className="org-switch">
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <button
                            type="button"
                            data-pop="company"
                            title={`Perusahaan: ${switcherLabel(active)}`}
                            aria-label={`Perusahaan: ${switcherLabel(active)}`}
                            aria-busy={busy}
                            data-test="company-switcher"
                        >
                            <Icon name="building" />
                            <span className="clip" data-test="company-switcher-value">
                                {active ? active.legal_name : 'Semua perusahaan'}
                            </span>
                            <Icon name="chev-down" small />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="start"
                        side="bottom"
                        sideOffset={6}
                        collisionPadding={16}
                        className="company-choices keep"
                    >
                        <Options value={value} onChoose={choose} />
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
            <div className="sep" role="separator" />
        </>
    );
}
