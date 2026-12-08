import { Link, router, usePage } from '@inertiajs/react';
import { ChevronsUpDown, LogOut } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SidebarMenu, SidebarMenuButton, SidebarMenuItem, useSidebar } from '@/components/ui/sidebar';
import { useInitials } from '@/hooks/use-initials';
import { useIsMobile } from '@/hooks/use-mobile';
import { actions } from '@/lib/actions';
import { accountNav, visibleEntries } from '@/lib/navigation';
import { logout } from '@/routes';

/** The account block at the foot of the sidebar, the rail and the phone drawer (docs/05-FLOWS.md §1). */
export function AccountMenu() {
    const { auth, companies } = usePage().props;
    const { state, setOpenMobile } = useSidebar();
    const isMobile = useIsMobile();
    const getInitials = useInitials();

    if (!auth.user) {
        return null;
    }

    const close = () => setOpenMobile(false);
    const entries = visibleEntries(accountNav, auth, companies);

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton
                            size="lg"
                            className="data-[state=open]:bg-sidebar-accent"
                            data-test="account-menu"
                        >
                            <span
                                aria-hidden="true"
                                className="flex size-8 shrink-0 items-center justify-center rounded-full bg-secondary text-xs font-semibold text-secondary-foreground"
                            >
                                {getInitials(auth.user.name)}
                            </span>
                            <span className="grid min-w-0 flex-1 text-left text-sm leading-tight">
                                <span className="truncate font-medium">{auth.user.name}</span>
                                <span className="truncate text-xs text-muted-foreground">{auth.user.role_label}</span>
                            </span>
                            <ChevronsUpDown className="ml-auto size-4" aria-hidden="true" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="w-(--radix-dropdown-menu-trigger-width) min-w-56 rounded-lg"
                        align="end"
                        side={isMobile ? 'top' : state === 'collapsed' ? 'right' : 'top'}
                    >
                        <DropdownMenuLabel className="font-normal">
                            <span className="block truncate font-medium">{auth.user.name}</span>
                            <span className="block truncate text-xs text-muted-foreground" data-test="role-label">
                                {auth.user.role_label}
                            </span>
                            <span className="block truncate text-xs text-muted-foreground">{auth.user.email}</span>
                        </DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        {entries.map((entry) => (
                            <DropdownMenuItem key={entry.title} asChild>
                                <Link href={entry.href} prefetch onClick={close} className="w-full cursor-pointer">
                                    <entry.icon aria-hidden="true" />
                                    {entry.title}
                                </Link>
                            </DropdownMenuItem>
                        ))}
                        <DropdownMenuSeparator />
                        <DropdownMenuItem asChild>
                            <Link
                                href={logout()}
                                as="button"
                                className="w-full cursor-pointer"
                                data-action="A-AUTH-03"
                                onClick={() => {
                                    close();
                                    router.flushAll();
                                }}
                            >
                                <LogOut aria-hidden="true" />
                                {actions['A-AUTH-03'].label}
                            </Link>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
