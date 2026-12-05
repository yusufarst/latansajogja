import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { SignInIllustration } from '@/components/shell/sign-in-illustration';
import { Wordmark } from '@/components/shell/wordmark';

type Props = { title: string; description?: string; children: ReactNode };

/** Sign-in pages (S-01…S-03): the form first on phones; a split screen with the illustration from 1024 px. */
export default function AuthLayout({ title, description, children }: Props) {
    return (
        <div className="grid min-h-dvh lg:grid-cols-2">
            <Head title={title} />
            <main className="flex flex-col justify-center px-6 py-10 sm:px-10">
                <div className="page-enter mx-auto flex w-full max-w-sm flex-col gap-8">
                    <Wordmark className="text-xl" />
                    <div className="flex flex-col gap-2">
                        <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                        {description && <p className="text-sm text-muted-foreground">{description}</p>}
                    </div>
                    {children}
                </div>
            </main>
            <div className="hidden items-center justify-center bg-primary p-12 lg:flex">
                <SignInIllustration className="w-full max-w-md" />
            </div>
        </div>
    );
}
