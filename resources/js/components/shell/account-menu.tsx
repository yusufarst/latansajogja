import { Link, router, usePage } from '@inertiajs/react';
import { LogOut, Search } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useSidebar } from '@/components/ui/sidebar';
import { requestOpenSearch } from '@/hooks/use-search-dialog';
import { useInitials } from '@/hooks/use-initials';
import { actions } from '@/lib/actions';
import { Icon } from '@/components/native/icon';
import { accountNav, visibleEntries } from '@/lib/navigation';
import { logout } from '@/routes';

/** The account block at the foot of the sidebar, the rail and the phone drawer (docs/05-FLOWS.md §1). */
export function AccountMenu() {
    const { auth, companies } = usePage().props;
    const { state, setOpenMobile, isMobile } = useSidebar();
    const getInitials = useInitials();

    if (!auth.user) {
        return null;
    }

    const close = () => setOpenMobile(false);
    const entries = visibleEntries(accountNav, auth, companies);

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button
                    className="me"
                    type="button"
                    data-test="account-menu"
                    aria-label={`Akun ${auth.user.name} ${auth.user.role_label}`}
                >
                    <span
                        className="av before:content-[attr(data-initials)]"
                        aria-hidden
                        data-initials={getInitials(auth.user.name)}
                    />
                    {(isMobile || state === 'expanded') && (
                        <>
                            <span className="grow">
                                <b className="clip">{auth.user.name} </b>
                                <small className="clip">{auth.user.role_label}</small>
                            </span>
                            <Icon name="chev-up" />
                        </>
                    )}
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent className="v3-account" align="start" side="top" sideOffset={6} collisionPadding={16}>
                <DropdownMenuLabel className="account-identity">
                    <span className="av" aria-hidden>
                        {getInitials(auth.user.name)}
                    </span>
                    <span className="min-w-0">
                        <span className="block truncate font-medium">{auth.user.name}</span>
                        <span className="block truncate text-xs text-muted-foreground" data-test="role-label">
                            {auth.user.role_label}
                        </span>
                        <span className="block truncate text-xs text-muted-foreground">{auth.user.email}</span>
                    </span>
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                <DropdownMenuItem
                    onSelect={() => {
                        close();
                        window.setTimeout(() => requestOpenSearch(false), 0);
                    }}
                >
                    <Search aria-hidden /> Pencarian cepat
                </DropdownMenuItem>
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
    );
}
