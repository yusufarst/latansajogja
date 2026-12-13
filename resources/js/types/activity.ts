import type { PageMeta } from '@/components/list/types';
import type { ActivityEntry } from '@/types/project';

/** One entry of S-74 *Riwayat aktivitas* (Settings\ActivityController): the project entry plus where it happened. */
export type OwnerActivityEntry = ActivityEntry & {
    company: { id: number; code: string; legal_name: string } | null;
    project: { id: number; number: string; href: string } | null;
};

/** The props of S-74 *Riwayat aktivitas* (A-AUD-01, owner only). */
export type OwnerActivityProps = {
    entries: { data: OwnerActivityEntry[]; meta: PageMeta };
    filters: { user: number | null; company: number | null; action: string | null; from: string; to: string };
    userOptions: { id: number; name: string }[];
    companyOptions: { id: number; code: string; legal_name: string }[];
    actionOptions: { value: string; label: string }[];
};
