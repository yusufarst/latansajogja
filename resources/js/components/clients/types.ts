export type ClientRow = {
    id: number;
    name: string;
    kind: string;
    kind_label: string;
    city: string | null;
    phone: string | null;
    contacts_count: number;
    is_active: boolean;
};

export type ClientDetail = {
    id: number;
    name: string;
    kind: string;
    address: string | null;
    city: string | null;
    npwp: string | null;
    phone: string | null;
    email: string | null;
    notes: string | null;
    is_active: boolean;
    version: number;
    updated_by_name: string | null;
};

export type ClientUnit = {
    id: number;
    name: string;
    address: string | null;
    city: string | null;
    is_active: boolean;
};

export type ClientContactRow = {
    id: number;
    client_unit_id: number | null;
    name: string;
    position: string | null;
    nip: string | null;
    phone: string | null;
    email: string | null;
    is_active: boolean;
    roles: string[];
};

export const clientTabs = ['data', 'kontak'] as const;
export type ClientTab = (typeof clientTabs)[number];
export const isClientTab = (value: string | null): value is ClientTab => value === 'data' || value === 'kontak';
export const clientTabLabels: Record<ClientTab, string> = { data: 'Data klien', kontak: 'Unit dan kontak' };
