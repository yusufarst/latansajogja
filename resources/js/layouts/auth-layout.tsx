import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Access } from '@/components/native/access';

type Props = { title: string; description?: string; children: ReactNode };

export default function AuthLayout({ title, description, children }: Props) {
    return (
        <>
            <Head title={title} />
            <Access title={title} description={description}>
                {children}
            </Access>
        </>
    );
}
