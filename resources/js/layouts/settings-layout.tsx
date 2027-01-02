import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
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
        <AppLayout
            title="Profil & keamanan"
            tabs={
                <nav aria-label="Profil & keamanan" className="tabs native-account-tabs">
                    <ul className="contents">
                        {tabs.map((tab) => {
                            const active = path === tab.href.url;

                            return (
                                <li key={tab.title}>
                                    <Link href={tab.href} prefetch aria-current={active ? 'page' : undefined}>
                                        {tab.title}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </nav>
            }
        >
            <section className="card native-preferences">
                <div className="card-b">{children}</div>
            </section>
        </AppLayout>
    );
}
