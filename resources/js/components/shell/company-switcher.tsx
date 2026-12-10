import { router, usePage } from '@inertiajs/react';
import { Building2, ChevronDown, ChevronsUpDown } from 'lucide-react';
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
import { SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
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
                <DropdownMenuRadioItem value="all" className="min-h-11 md:min-h-9" data-test="company-option-all">
                    Semua perusahaan
                </DropdownMenuRadioItem>
                {companies.map((company) => (
                    <DropdownMenuRadioItem
                        key={company.id}
                        value={String(company.id)}
                        className="min-h-11 items-start py-2 md:min-h-9"
                        data-test={`company-option-${company.id}`}
                    >
                        <span className="grid min-w-0">
                            <span className="font-medium">{company.code}</span>
                            <span className="text-xs break-words whitespace-normal text-muted-foreground">
                                {company.legal_name}
                            </span>
                        </span>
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
    const { companies, companyFilter } = usePage().props;
    const { busy, choose } = useCompanyChoice();

    if (companies.length < 2) {
        return null;
    }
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
                <DropdownMenuContent align="end" className="w-72 max-w-[calc(100vw-2rem)]">
                    <Options value={value} onChoose={choose} />
                </DropdownMenuContent>
            </DropdownMenu>
        );
    }

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton
                            size="lg"
                            tooltip={`Perusahaan: ${switcherLabel(active)}`}
                            className="data-[state=open]:bg-sidebar-accent"
                            aria-busy={busy}
                            data-test="company-switcher"
                        >
                            <Building2 aria-hidden="true" />
                            <span className="grid min-w-0 flex-1 text-left text-sm leading-tight">
                                <span className="truncate text-xs text-muted-foreground">Perusahaan</span>
                                <span className="truncate font-medium" data-test="company-switcher-value">
                                    {active ? active.code : 'Semua perusahaan'}
                                </span>
                            </span>
                            <ChevronsUpDown className="ml-auto size-4" aria-hidden="true" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="start"
                        side="bottom"
                        className="w-(--radix-dropdown-menu-trigger-width) min-w-64"
                    >
                        <Options value={value} onChoose={choose} />
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
