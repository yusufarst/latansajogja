import type { Auth, ScopedCompany, TemporaryPasswordFlash } from '@/types/auth';
import type { FlashToast } from '@/types/ui';

declare module 'react' {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars -- merging requires the same type parameter
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        flashDataType: {
            toast?: FlashToast;
            temporary_password?: TemporaryPasswordFlash;
            /** A-PRJ-04: the project version after the grid was saved. */
            saved?: { version: number };
        };
        sharedPageProps: {
            name: string;
            auth: Auth;
            companies: ScopedCompany[];
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
