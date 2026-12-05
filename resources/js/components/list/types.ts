export type PageMeta = {
    from: number | null;
    to: number | null;
    total: number;
    current_page: number;
    last_page: number;
};

export type Paged<T> = { data: T[]; meta: PageMeta };

export type StatusFilter = 'aktif' | 'nonaktif' | 'semua';

export const statusOptions: { value: StatusFilter; label: string }[] = [
    { value: 'aktif', label: 'Aktif' },
    { value: 'nonaktif', label: 'Nonaktif' },
    { value: 'semua', label: 'Semua' },
];
