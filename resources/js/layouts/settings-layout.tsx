import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { edit as passwordEdit } from '@/routes/password';
import { edit as profileEdit } from '@/routes/profile';
import { edit as twoFactorEdit } from '@/routes/two-factor';

const tabs = [
    { title: 'Profil', href: profileEdit() },
    { title: 'Kata sandi', href: passwordEdit() },
    { title: 'Verifikasi dua langkah', href: twoFactorEdit() },
];

/** S-73 Profil & keamanan: one page title, three tabs (profile, password, two-step verification). */
export default function SettingsLayout({ children }: { children: ReactNode }) {
    const { url } = usePage();
    const path = new URL(url, 'http://x').pathname;

    return (
        <AppLayout title="Profil & keamanan">
            <nav
                aria-label="Profil & keamanan"
                className="-mx-4 overflow-x-auto border-b border-border px-4 md:mx-0 md:px-0"
            >
                <ul className="flex gap-1">
                    {tabs.map((tab) => {
                        const active = path === tab.href.url;

                        return (
                            <li key={tab.title}>
                                <Link
                                    href={tab.href}
                                    prefetch
                                    aria-current={active ? 'page' : undefined}
                                    className={cn(
                                        'inline-flex min-h-11 items-center border-b-2 px-3 text-sm whitespace-nowrap',
                                        active
                                            ? 'border-primary font-semibold text-foreground'
                                            : 'border-transparent text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    {tab.title}
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            </nav>
            <div className="max-w-xl">{children}</div>
        </AppLayout>
    );
}
