import type { ReceiptResult, RecordResult } from '@/components/stock/types';
import type { StockShortage, ReturnResult } from '@/types/delivery';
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
            /** A-STK-01: the receipt that was just saved (S-45 result panel). */
            /** A-DLV-08 sends the return that was just saved instead. */
            result?: ReceiptResult | ReturnResult;
            /** A-STK-03: the issue that was just saved (S-46 result panel). */
            issueResult?: RecordResult;
            /** A-STK-06: the count that was just posted (S-47 result panel). */
            countResult?: RecordResult;
            /** A-DLV-01 / A-DOC-06: the products a Surat Jalan cannot be finalized for (M16). */
            shortages?: StockShortage[];
        };
        sharedPageProps: {
            name: string;
            auth: Auth;
            companies: ScopedCompany[];
            /** The company the switcher narrows every list and figure to (A-DASH-02); null = Semua perusahaan. */
            companyFilter: number | null;
            sidebarOpen: boolean;
            workspace: {
                active: number | null;
                company: number | null;
                recent: Array<{
                    id: number;
                    company_id: number;
                    title: string;
                    number: string;
                    href: string;
                    documents: string;
                    items: string;
                    order: string;
                    deliveries: string;
                    billing: string;
                    costs: string | null;
                    activity: string;
                }>;
            };
            [key: string]: unknown;
        };
    }
}
